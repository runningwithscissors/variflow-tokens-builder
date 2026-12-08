<?php

namespace BisonDigital\VariflowBuilder\Craft\console\controllers;

use BisonDigital\VariflowBuilder\Craft\content\CraftContentLookup;
use BisonDigital\VariflowBuilder\Craft\Plugin;
use BisonDigital\VariflowBuilder\Craft\services\Parts;
use BisonDigital\VariflowBuilder\Library\Parts\Issue;
use BisonDigital\VariflowBuilder\Library\Patterns\PatternExport;
use craft\console\Controller;

/**
 * A pattern saved in the editor, written to a pattern file for version control (EE's
 * variflow:builder:export-pattern): <name>.pattern.json into templates/_sections/patterns/ (or
 * --out), refusing to overwrite without --force, then the written file checked as verify checks
 * it. --delete-db, after a clean export into templates/_sections/patterns/, removes the saved row:
 * the file takes over, and copies on pages keep working (they find their pattern by name).
 * Exit codes as variflow-builder/verify's: 0 clean, 1 problems in the written file, 2 can't run.
 *
 *   php craft variflow-builder/export-pattern <name> [--site=<handle|id>] [--out=<dir>] [--force] [--delete-db]
 */
class ExportPatternController extends Controller
{
    public $defaultAction = 'index';

    /** @var string|null Site handle or ID (default: the primary site). */
    public $site = null;

    /** @var string|null Write into this folder instead of templates/_sections/patterns/. */
    public $out = null;

    /** @var bool Overwrite a file that's there. */
    public $force = false;

    /** @var bool After a clean export into templates/_sections/patterns/, remove the saved pattern. */
    public $deleteDb = false;

    public function options($actionID): array
    {
        return array_merge(parent::options($actionID), ['site', 'out', 'force', 'deleteDb']);
    }

    /** Write a saved pattern to <name>.pattern.json and verify the file. */
    public function actionIndex(string $name = ''): int
    {
        if ($name === '') {
            $this->stderr("Name the saved pattern: php craft variflow-builder/export-pattern <name> [--site=<handle|id>] [--out=<dir>] [--force] [--delete-db]\n");

            return PatternExport::CANT_RUN;
        }
        try {
            $site = Parts::site($this->site);
        } catch (\InvalidArgumentException $e) {
            $this->stderr($e->getMessage() . "\n");

            return PatternExport::CANT_RUN;
        }
        $siteId = (int) $site->id;
        $plugin = Plugin::getInstance();
        $store = $plugin->patterns->store();
        $saved = $store->byName($siteId, $name);
        if ($saved === null) {
            $names = array_map(static fn ($p) => $p->name, $store->all($siteId));
            $this->stderr(sprintf("There's no saved pattern \"%s\" on %s. Saved: %s.\n", $name, $site->handle, $names === [] ? 'none' : implode(', ', $names)));

            return PatternExport::CANT_RUN;
        }
        $loader = $plugin->parts->loader();
        $own = Parts::folder() . '/patterns';
        $dir = is_string($this->out) && $this->out !== '' ? rtrim($this->out, '/') : $own;
        $isOwn = ! is_string($this->out) || $this->out === '' || (realpath($dir) !== false && realpath($dir) === realpath($own));
        if ($this->deleteDb && ! $isOwn) {
            $this->stderr(sprintf("--delete-db needs the file in templates/_sections/patterns (%s), where it takes over from the saved pattern.\n", $own));

            return PatternExport::CANT_RUN;
        }
        try {
            $file = PatternExport::write($saved, $dir, (bool) $this->force);
        } catch (\RuntimeException $e) {
            $this->stderr($e->getMessage() . "\n");

            return PatternExport::CANT_RUN;
        }
        $this->stdout(sprintf("Wrote %s (%s, version %d, %s).\n", $file, $saved->label, $saved->version, $saved->lock));

        $pages = $plugin->pages;
        $loader->reset();
        $issues = PatternExport::verify($file, $pages->parts($siteId), $loader->maxDepth(), $pages->tokens($siteId), new CraftContentLookup($siteId));
        $errors = array_values(array_filter($issues, static fn (Issue $i) => $i->isError()));
        foreach ($issues as $i) {
            $line = sprintf("  %s %s: %s\n", $i->isError() ? 'error' : 'warning', $i->where() ?: basename($file), $i->message);
            $i->isError() ? $this->stderr($line) : $this->stdout($line);
        }
        if ($errors !== []) {
            $this->stderr(sprintf("The file has %d problem%s: fix the saved pattern (Builder › Patterns) and export again.\n", count($errors), count($errors) === 1 ? '' : 's'));

            return PatternExport::PROBLEMS;
        }
        $this->stdout("Verify: the file is clean.\n");
        if ($this->deleteDb) {
            $plugin->patterns->delete($saved);
            $this->stdout(sprintf("Removed the saved pattern: %s takes over (copies on pages find it by its name, %s).\n", basename($file), $saved->name));
        }

        return PatternExport::OK;
    }
}
