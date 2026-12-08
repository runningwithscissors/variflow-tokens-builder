<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Edit;

use BisonDigital\VariflowBuilder\Library\Parts\Issue;
use BisonDigital\VariflowBuilder\Library\Parts\Part;
use BisonDigital\VariflowBuilder\Library\Parts\PartSet;

/**
 * Checks a draft of one part (or its removal) with the same checks as verify, without touching the
 * real files: the site's parts folder is copied to a scratch folder with the draft in place, and
 * both passes run on the copy. Then:
 *
 *   own         the issues in the draft's own two files
 *   introduced  issues elsewhere (another part, a pattern, the site) that the current files don't
 *               have: a component another one accepts, removed; a field a pattern fills, renamed
 *
 * An error in either blocks the save. Problems the site already has elsewhere don't: they aren't
 * this edit's doing, and verify still reports them.
 */
final class DraftCheck
{
    /**
     * @param \Closure(string $templatesBase): array{0: list<Issue>, 1: ?PartSet} $verify both passes for this site on a templates base: its issues, and its parts
     */
    public function __construct(
        private readonly PartFiles $files,
        private readonly string $site,
        private readonly string $scratch,
        private readonly \Closure $verify,
    ) {
    }

    public function run(PartSource $draft): CheckResult
    {
        $base = $this->files->draftCopy($draft, $this->scratch, $this->site);
        try {
            [$after, $set] = ($this->verify)($base);
        } finally {
            PartFiles::discard($base);
        }
        [$before] = ($this->verify)(dirname($this->files->folder, 2));

        $mine = [$draft->jsonFile() => true, $draft->htmlFile() => true];
        $seen = [];
        foreach ($before as $issue) {
            $seen[self::key($issue)] = true;
        }
        $own = [];
        $introduced = [];
        foreach ($after as $issue) {
            if ($issue->file !== null && isset($mine[$issue->file])) {
                $own[] = $issue;
            } elseif (! isset($seen[self::key($issue)])) {
                $introduced[] = $issue;
            }
        }
        $part = null;
        if ($set !== null && $draft->exists()) {
            $part = $draft->isSection() ? $set->section($draft->name) : $set->component($draft->name);
        }

        return new CheckResult($draft, $own, $introduced, $part);
    }

    /** Line numbers left out: a draft that adds lines moves other parts' issues nowhere, but its own. */
    private static function key(Issue $i): string
    {
        return $i->severity . '|' . $i->code . '|' . ($i->file ?? '') . '|' . $i->pointer . '|' . $i->message;
    }
}
