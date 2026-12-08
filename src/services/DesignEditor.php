<?php

namespace BisonDigital\VariflowBuilder\Craft\services;

use BisonDigital\VariflowBuilder\Craft\content\CraftTreeStore;
use BisonDigital\VariflowBuilder\Craft\Plugin;
use BisonDigital\VariflowBuilder\Library\Design\DesignCheck;
use BisonDigital\VariflowBuilder\Library\Edit\EditConflict;
use BisonDigital\VariflowBuilder\Library\Edit\PartSource;
use BisonDigital\VariflowBuilder\Library\Edit\Revision;
use Craft;

/**
 * S3b (EE's Service/DesignEditor): Builder › Design's file work on Craft. design.json is one file
 * for every site (templates/_sections/design.json), so the check reads every site's page trees,
 * and its revisions are kept under the primary site (kind "design", the last 20, as parts). Who
 * may edit: PartEditor's rules (cpEditing / allowAdminChanges, the "Edit parts" permission), and
 * only without Variflow Tokens.
 */
final class DesignEditor
{
    public const KIND = 'design';
    public const NAME = 'design';

    public static function refusal(): ?string
    {
        if (Gate::mode() !== Gate::MODE_DESIGN) {
            return self::string('tokens');
        }

        return PartEditor::refusal('edit');
    }

    /** The site whose revisions hold the file's history: the primary site. */
    public static function siteId(): int
    {
        return (int) Craft::$app->getSites()->getPrimarySite()->id;
    }

    public static function path(): string
    {
        return Gate::designPath();
    }

    /** The file's text, or null when there's none. */
    public function read(): ?string
    {
        $path = self::path();
        $text = is_file($path) ? file_get_contents($path) : false;

        return $text === false ? null : $text;
    }

    public static function hash(?string $text): string
    {
        return $text === null ? 'none' : sha1($text);
    }

    public function check(string $json): DesignCheck
    {
        return DesignCheck::run($json, $this->read(), $this->rows());
    }

    /**
     * Checks and, when nothing blocks, writes $json and keeps a revision.
     *
     * @throws EditConflict the file changed since $expected
     * @throws \RuntimeException it couldn't be written
     */
    public function save(string $json, string $expected): DesignCheck
    {
        $current = $this->read();
        if (self::hash($current) !== $expected) {
            throw new EditConflict(self::source($current));
        }
        $check = $this->check($json);
        if ($check->blocks()) {
            return $check;
        }
        $path = self::path();
        $dir = dirname($path);
        if (! is_dir($dir) && ! @mkdir($dir, 0775, true) && ! is_dir($dir)) {
            throw new \RuntimeException(sprintf('Couldn\'t make the folder %s.', $dir));
        }
        $tmp = $path . '.tmp-' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, $json) === false || ! @rename($tmp, $path)) {
            @unlink($tmp);
            throw new \RuntimeException(sprintf('Couldn\'t write %s. Check the folder is writable by the web server.', $path));
        }
        Plugin::getInstance()->partEditor->history()->saved(self::siteId(), self::source($current), self::source($json), Patterns::member(), time());
        Gate::reset();
        Plugin::getInstance()->parts->loader()->reset();

        return $check;
    }

    /** @return list<Revision> newest first */
    public function revisions(): array
    {
        try {
            return Plugin::getInstance()->partEditor->history()->store()->list(self::siteId(), self::KIND, self::NAME, 20);
        } catch (\Throwable) {
            return [];
        }
    }

    public function revision(int $id): ?Revision
    {
        $r = Plugin::getInstance()->partEditor->history()->store()->get($id);

        return $r !== null && $r->siteId === self::siteId() && $r->kind === self::KIND ? $r : null;
    }

    /** The page form's copy: EE's variflow_builder_ds_* strings, without the prefix. @return array<string, string> */
    public static function strings(): array
    {
        $out = [];
        foreach (Editor::language() as $key => $value) {
            if (is_string($key) && str_starts_with($key, 'variflow_builder_ds_')) {
                $out[substr($key, 20)] = (string) $value;
            }
        }

        return $out;
    }

    public static function string(string $key): string
    {
        return self::strings()[$key] ?? $key;
    }

    /** Every site's page trees (the file is shared). @return list<array{entry_id: int, title: string, data: string}> */
    private function rows(): array
    {
        $store = new CraftTreeStore();
        $out = [];
        foreach (Craft::$app->getSites()->getAllSiteIds() as $siteId) {
            array_push($out, ...$store->rows((int) $siteId));
        }

        return $out;
    }

    private static function source(?string $json): PartSource
    {
        return new PartSource(self::KIND, self::NAME, $json, null, 'json');
    }
}
