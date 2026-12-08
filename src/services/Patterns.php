<?php

namespace BisonDigital\VariflowBuilder\Craft\services;

use BisonDigital\VariflowBuilder\Craft\content\CraftContentLookup;
use BisonDigital\VariflowBuilder\Craft\content\CraftTreeStore;
use BisonDigital\VariflowBuilder\Craft\editor\CraftThumbnails;
use BisonDigital\VariflowBuilder\Craft\patterns\CraftPatternStore;
use BisonDigital\VariflowBuilder\Craft\Plugin;
use BisonDigital\VariflowBuilder\Library\Editor\EditorData;
use BisonDigital\VariflowBuilder\Library\Page\FieldSettings;
use BisonDigital\VariflowBuilder\Library\Parts\Issue;
use BisonDigital\VariflowBuilder\Library\Parts\Pattern;
use BisonDigital\VariflowBuilder\Library\Parts\Thumbnails;
use BisonDigital\VariflowBuilder\Library\Patterns\Copies;
use BisonDigital\VariflowBuilder\Library\Patterns\PatternSaver;
use BisonDigital\VariflowBuilder\Library\Patterns\SavedPattern;
use Craft;
use craft\base\Component;

/**
 * Saved patterns ($plugin->patterns), as EE's Service\Patterns: who may save them (the "Save
 * patterns" user permission; admins always may), saving with the file patterns' checks
 * (PatternSaver), usage across Builder fields, deleting. The rows are CraftPatternStore's; the
 * parts loader reads them in beside the pattern files (Parts::loader()).
 */
class Patterns extends Component
{
    private ?CraftPatternStore $store = null;

    public function store(): CraftPatternStore
    {
        return $this->store ??= new CraftPatternStore();
    }

    /** May the current user save and manage patterns? */
    public static function can(): bool
    {
        $user = Craft::$app->getUser();

        return $user->getIsAdmin() || $user->checkPermission(Plugin::PERMISSION_PATTERNS);
    }

    /** May the current user work on $siteId (Craft's "Edit site" permission, on a multi-site install)? */
    public static function siteAccess(int $siteId): bool
    {
        $site = Craft::$app->getSites()->getSiteById($siteId);
        if ($site === null) {
            return false;
        }

        return ! Craft::$app->getIsMultiSite() || Craft::$app->getUser()->checkPermission('editSite:' . $site->uid);
    }

    public static function member(): int
    {
        return (int) (Craft::$app->getUser()->getId() ?? 0);
    }

    public function saver(int $siteId): PatternSaver
    {
        $pages = Plugin::getInstance()->pages;

        return new PatternSaver($pages->parts($siteId), Plugin::getInstance()->parts->loader()->maxDepth(), $pages->tokens($siteId), new CraftContentLookup($siteId));
    }

    /**
     * Check a draft and, when it's clean and $write, store it.
     *
     * @return array{ok: bool, issues: list<Issue>, saved: ?SavedPattern, pattern: ?Pattern}
     */
    public function save(SavedPattern $draft, bool $write = true): array
    {
        $result = $this->saver($draft->siteId)->check($draft);
        $ok = ! PatternSaver::hasErrors($result['issues']);
        if (! $ok || ! $write) {
            return ['ok' => $ok, 'issues' => $result['issues'], 'saved' => null, 'pattern' => $result['pattern']];
        }
        $saved = $this->store()->save($draft);
        $this->fresh();

        return ['ok' => true, 'issues' => $result['issues'], 'saved' => $saved, 'pattern' => $this->pattern($saved->siteId, $saved->name)];
    }

    /** A pattern as the site's parts have it now, or null. */
    public function pattern(int $siteId, string $name): ?Pattern
    {
        foreach (Plugin::getInstance()->pages->parts($siteId)->patterns() as $p) {
            if ($p->name === $name) {
                return $p;
            }
        }

        return null;
    }

    /** The editor data's entry for a pattern. @return array<string, mixed> */
    public function entry(int $siteId, Pattern $pattern, FieldSettings $settings): array
    {
        $pages = Plugin::getInstance()->pages;

        return EditorData::patternEntry($pattern, $settings, $pages->parts($siteId), $pages->tokens($siteId), new Thumbnails(new CraftThumbnails($siteId)));
    }

    public function delete(SavedPattern $pattern): void
    {
        $this->store()->delete((int) $pattern->id);
        $this->fresh();
    }

    /** Re-read parts (and saved patterns) on the next request for them. */
    public function fresh(): void
    {
        Plugin::getInstance()->parts->loader()->reset();
        $this->store()->forget();
    }

    /**
     * Copies per pattern across the site's Builder pages ({copies, pages, outdated} by name), read
     * from Builder fields' values on canonical entries (Builder › Patterns only).
     *
     * @param array<string, int> $versions
     * @return array<string, array{copies: int, pages: int, outdated: int}>
     */
    public function usage(int $siteId, array $versions = []): array
    {
        $values = [];
        foreach ((new CraftTreeStore())->rows($siteId, null, '"pattern"') as $row) {
            $values[] = $row['data'];
        }

        return Copies::usage($values, $versions);
    }

    /** Names by user ID. @param list<int> $ids @return array<int, string> */
    public static function names(array $ids): array
    {
        $out = [];
        foreach (array_values(array_unique(array_filter($ids))) as $id) {
            $user = Craft::$app->getUsers()->getUserById($id);
            if ($user !== null) {
                $out[$id] = (string) ($user->getName() ?: $user->username);
            }
        }

        return $out;
    }
}
