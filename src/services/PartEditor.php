<?php

namespace BisonDigital\VariflowBuilder\Craft\services;

use BisonDigital\VariflowBuilder\Craft\content\CraftContentLookup;
use BisonDigital\VariflowBuilder\Craft\content\CraftTreeStore;
use BisonDigital\VariflowBuilder\Craft\editor\CraftThumbnails;
use BisonDigital\VariflowBuilder\Craft\patterns\CraftRevisionStore;
use BisonDigital\VariflowBuilder\Craft\Plugin;
use BisonDigital\VariflowBuilder\Library\Edit\CheckResult;
use BisonDigital\VariflowBuilder\Library\Edit\DraftCheck;
use BisonDigital\VariflowBuilder\Library\Edit\History;
use BisonDigital\VariflowBuilder\Library\Edit\PartFiles;
use BisonDigital\VariflowBuilder\Library\Edit\PartSource;
use BisonDigital\VariflowBuilder\Library\Edit\PartUsage;
use BisonDigital\VariflowBuilder\Library\Parts\Loader;
use BisonDigital\VariflowBuilder\Library\Parts\PartialSyntax;
use BisonDigital\VariflowBuilder\Library\Verify\Verifier;
use Craft;
use craft\base\Component;

/**
 * Editing sections and components in the CP (Builder › Parts › Edit), as EE's PartEditor: who
 * may, the draft check, saving with revisions, deleting, and where a part is used. The files are
 * templates/_sections/<name>.<kind>.json and .twig.
 *
 * Parts are template code, so editing them is off where Craft's admin changes are
 * (allowAdminChanges false, as on a production site whose templates are deployed), unless
 * config/variflow-builder.php's `cpEditing` says otherwise. Users need Builder's "Edit parts",
 * "Create parts" or "Delete parts" permission; admins always may.
 */
class PartEditor extends Component
{
    /** what => Builder's permission */
    public const PERMISSIONS = ['edit' => 'variflowBuilder-editParts', 'create' => 'variflowBuilder-createParts', 'delete' => 'variflowBuilder-deleteParts'];

    private ?History $history = null;

    public static function enabled(): bool
    {
        $config = Parts::config()['cpEditing'] ?? null;

        return $config === null ? (bool) Craft::$app->getConfig()->getGeneral()->allowAdminChanges : (bool) $config;
    }

    public static function can(string $what = 'edit'): bool
    {
        $user = Craft::$app->getUser();

        return $user->getIsAdmin() || $user->checkPermission(self::PERMISSIONS[$what] ?? self::PERMISSIONS['edit']);
    }

    /** Why the current user can't $what ("edit", "create", "delete") here, or null. */
    public static function refusal(string $what = 'edit'): ?string
    {
        if (! self::enabled()) {
            return 'Editing parts in the control panel is off on this site (Craft\'s allowAdminChanges is off, or config/variflow-builder.php sets cpEditing to false): change them in templates/_sections and deploy.';
        }
        if (! self::can($what)) {
            return match ($what) {
                'create' => 'You can\'t create parts: you need Variflow Builder\'s "Create parts" permission.',
                'delete' => 'You can\'t delete parts: you need Variflow Builder\'s "Delete parts" permission.',
                default => 'You can\'t edit parts: you need Variflow Builder\'s "Edit parts" permission.',
            };
        }

        return null;
    }

    public function files(): PartFiles
    {
        return new PartFiles(Parts::folder(), self::scratch(), PartialSyntax::twig()->ext);
    }

    public function history(): History
    {
        return $this->history ??= new History(new CraftRevisionStore());
    }

    public function check(int $siteId, PartSource $draft): CheckResult
    {
        $site = Craft::$app->getSites()->getSiteById($siteId) ?? throw new \InvalidArgumentException('There\'s no site ' . $siteId . '.');
        $handle = (string) $site->handle;
        $tokens = Gate::tokens($siteId);
        $real = dirname(Parts::folder(), 2);
        $verify = function (string $base) use ($siteId, $handle, $tokens, $real): array {
            // The real templates/_sections, or the draft's copy (<base>/<site>/_sections: DraftCheck).
            $loader = self::loaderAt(static fn (string $site): string => $base === $real ? Parts::folder() : $base . '/' . $site . '/' . Loader::FOLDER);
            if ($tokens === null) {
                // Without a live build only the structural checks run (the page says so).
                $set = $loader->load($handle);

                return [$set->issues, $set];
            }
            $result = (new Verifier($loader, new CraftContentLookup($siteId), new CraftThumbnails($siteId)))->verify($siteId, $handle, $tokens);

            return [$result->issues(), $result->parts];
        };

        return (new DraftCheck($this->files(), $handle, self::scratch(), $verify))->run($draft);
    }

    /**
     * Checks $draft and, when nothing blocks, writes it (if the files still hash to $expected) and
     * keeps revisions.
     *
     * @throws \BisonDigital\VariflowBuilder\Library\Edit\EditConflict
     * @throws \RuntimeException a file couldn't be written
     */
    public function save(int $siteId, PartSource $draft, string $expected): CheckResult
    {
        $result = $this->check($siteId, $draft);
        if ($result->blocks()) {
            return $result;
        }
        $was = $this->files()->write($draft, $expected);
        $this->history()->saved($siteId, $was, $draft, Patterns::member(), time());
        $this->fresh();

        return $result;
    }

    /**
     * Deletes a part no page uses, when removing it breaks nothing else.
     *
     * @return CheckResult|list<array{entry_id: int, title: string, count: int}> the check when it blocks, the pages when it's used; [] when deleted
     * @throws \BisonDigital\VariflowBuilder\Library\Edit\EditConflict
     */
    public function delete(int $siteId, string $kind, string $name, string $expected): CheckResult|array
    {
        $pages = $this->usage($siteId, $kind, $name);
        if ($pages !== []) {
            return $pages;
        }
        $current = $this->files()->read($kind, $name);
        $result = $this->check($siteId, $current->removed());
        if ($result->blocks()) {
            return $result;
        }
        $was = $this->files()->delete($kind, $name, $expected);
        $this->history()->saved($siteId, $was, $was->removed(), Patterns::member(), time());
        $this->fresh();

        return [];
    }

    /** Pages (canonical entries) on the site whose Builder fields use the part. @return list<array{entry_id: int, title: string, count: int}> */
    public function usage(int $siteId, string $kind, string $name): array
    {
        try {
            return PartUsage::pages((new CraftTreeStore())->rows($siteId, null, '"' . $name . '"'), $kind, $name);
        } catch (\Throwable) {
            return [];
        }
    }

    private function fresh(): void
    {
        Plugin::getInstance()->parts->loader()->reset();
    }

    /** A loader like Parts::loader() over another folder (a draft's copy). */
    private static function loaderAt(\Closure $folder): Loader
    {
        $config = Parts::config();

        return new Loader(
            Parts::folder(),
            max(1, (int) ($config['maxDepth'] ?? Parts::DEFAULT_MAX_DEPTH)),
            static function (string $handle): array {
                $site = Craft::$app->getSites()->getSiteByHandle($handle);

                return $site === null ? [] : Plugin::getInstance()->patterns->store()->all((int) $site->id);
            },
            Parts::spacing(),
            PartialSyntax::twig(),
            $folder,
        );
    }

    /** Where drafts are copied to be checked: Craft's temp folder. */
    private static function scratch(): string
    {
        $dir = Craft::$app->getPath()->getTempPath() . '/variflow-builder';
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        return is_dir($dir) && is_writable($dir) ? $dir : sys_get_temp_dir();
    }
}
