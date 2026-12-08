<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Page;

use BisonDigital\VariflowBuilder\Library\Parts\ContentLookup;
use BisonDigital\VariflowBuilder\Library\Parts\Issue;
use BisonDigital\VariflowBuilder\Library\Parts\PartSet;
use BisonDigital\VariflowBuilder\Library\Parts\Pattern;
use BisonDigital\VariflowBuilder\Library\Parts\TreeValidator;
use BisonDigital\VariflowBuilder\Library\Tokens\TokenSource;

/**
 * Everything a page must pass to be saved: the tree's own rules (TreeValidator, structural and
 * against the live build: nesting, fit, the depth cap, required fields, field types, appearance
 * values, query controls), ids, and the field's rules for what editors add (allowed shells and
 * patterns, open sections), locks on pattern copies and detaching.
 *
 * Each issue's message starts with the node it's about ("Section 2 (Section) › column 1 › Card ›
 * look: …"); its pointer is the JSON pointer into the page.
 */
final class PageValidator
{
    public function __construct(
        private readonly PartSet $set,
        private readonly FieldSettings $settings,
        private readonly ?TokenSource $tokens = null,
        private readonly ?ContentLookup $content = null,
        private readonly ?LicencePolicy $licence = null,
    ) {
    }

    /**
     * @param array<string, mixed>      $tree
     * @param array<string, mixed>|null $previous what the field held before this save (policy
     *                                            checks apply to what's new or changed)
     * @return list<Issue>
     */
    public function validate(array $tree, ?array $previous = null): array
    {
        $raw = [];
        $kept = $this->keptNodes($tree, $previous ?? PageTree::blank());
        foreach ((new TreeValidator($this->set, $this->settings->maxDepth, field: $this->settings))->page($tree) as $issue) {
            $code = $issue->code;
            // B9: limits are worked out below, knowing what's new.
            if (in_array($code, Limits::CODES, true)) {
                continue;
            }
            // B7: a part the field doesn't allow is a content problem on a page that held it
            // before (it renders as it did); one that's new in this save is refused.
            if (in_array($code, [Restrictions::COMPONENT, Restrictions::LAYOUT], true) && ! isset($kept[$issue->pointer])) {
                $code = $code === Restrictions::COMPONENT ? Restrictions::NEW_COMPONENT : Restrictions::NEW_LAYOUT;
            }
            $raw[] = [$code, $issue->pointer, $issue->message];
        }
        // B9: the extras past the field's per-page limits; new ones first, and those are refused.
        if (is_array($tree['sections'] ?? null) && array_is_list($tree['sections'])) {
            foreach (Limits::inPage($this->settings, $tree, $kept + $this->keptSections($tree, $previous ?? PageTree::blank())) as $found) {
                $raw[] = [$found['code'], $found['pointer'], Limits::message($found, $this->set)];
            }
        }
        if ($this->tokens !== null) {
            foreach ((new TreeValidator($this->set, $this->settings->maxDepth, $this->tokens, $this->content))->page($tree) as $issue) {
                $raw[] = [$issue->code, $issue->pointer, $issue->message];
            }
        }
        foreach (Ids::problems($tree) as $pointer => $message) {
            $raw[] = ['bad_id', $pointer, ucfirst($message)];
        }
        array_push($raw, ...$this->policy($tree, $previous ?? PageTree::blank()));
        array_push($raw, ...$this->locks($tree));
        array_push($raw, ...$this->fixed($tree));
        array_push($raw, ...$this->empties($tree));
        array_push($raw, ...$this->licence($tree, $previous ?? PageTree::blank()));

        return $this->issues($tree, $raw);
    }

    /**
     * The licence policy (LicencePolicy): after the trial, page layout is locked. Anything but
     * field values that differs from what the entry held is `license_lapsed`, an integrity
     * problem (SavePolicy always refuses it). A save that changes only field values passes.
     *
     * @return list<array{0: string, 1: string, 2: string}>
     */
    public function licence(array $tree, array $previous): array
    {
        if ($this->licence === null || ! $this->licence->locksComposition()) {
            return [];
        }
        $rules = new LockRules($this->tokens === null ? null : function (string $ref): string {
            $name = $this->tokens->output($ref, 'name');

            return $name === '' ? $ref : $name;
        });
        $out = [];
        foreach ($rules->composition($tree, $previous) as $pointer => $message) {
            $out[] = [LicencePolicy::CODE, $pointer, rtrim($message, '.') . '. ' . self::LAPSED_NOTE];
        }

        return $out;
    }

    /** What every license_lapsed message ends with. */
    public const LAPSED_NOTE = 'Builder\'s licence has lapsed, so page layout is locked; text and images can still be edited.';

    /** B6a: field types whose value is a section's own content (a hero's photo, say). */
    private const CONTENT_TYPES = ['text', 'textarea', 'richtext', 'url', 'link', 'image', 'entries'];

    /**
     * B6a: empty sections, a content problem (SavePolicy) the publish check lists with a fix. A
     * section is empty when nothing in its layouts is a component and none of its own content
     * fields (text, links, images, picks) is filled in. Empty columns aren't problems: a column
     * left empty is blank space an editor may want, so emptyColumns() lists them for the publish
     * check's advice instead. Locked and structured pattern copies and fixed shells are left
     * alone: their structure is the pattern's or the shell's.
     *
     * @return list<array{0: string, 1: string, 2: string}>
     */
    public function empties(array $tree): array
    {
        return $this->scanEmpties($tree)[0];
    }

    /**
     * The empty columns of sections that aren't empty themselves, as `empty_column` issues (with
     * their place in the message), for the publish check's advice: never a reason to refuse a
     * save. Fixes::fixFor() offers the same "remove the column" fix for them as before.
     *
     * @return list<Issue>
     */
    public function emptyColumns(array $tree): array
    {
        return $this->issues($tree, $this->scanEmpties($tree)[1]);
    }

    /**
     * The empty column advice for the validate endpoint's `advice`: one row per column, with its
     * layout's id, the column's key ("columns/1") and its fix, if there is one.
     *
     * @return list<array<string, mixed>>
     */
    public function emptyColumnAdvice(array $tree, ?Fixes $fixes): array
    {
        $out = [];
        foreach ($this->emptyColumns($tree) as $issue) {
            $pointer = (string) $issue->pointer;
            $layout = PageTree::at($tree, (string) preg_replace('#/columns/\d+$#', '', $pointer));
            $out[] = [
                'code' => 'empty_column',
                'message' => $issue->message,
                'count' => 1,
                'ids' => is_string($layout['id'] ?? null) ? [$layout['id']] : [],
                'key' => preg_match('#(columns/\d+)$#', $pointer, $m) === 1 ? $m[1] : null,
                'fix' => $fixes?->fixFor($tree, $issue),
            ];
        }

        return $out;
    }

    /** @return array{0: list<array{0: string, 1: string, 2: string}>, 1: list<array{0: string, 1: string, 2: string}>} sections, columns */
    private function scanEmpties(array $tree): array
    {
        $sections = [];
        $empty = [];
        foreach (PageTree::sections($tree) as $i => $section) {
            if (! is_array($section) || $this->set->section((string) ($section['section'] ?? '')) === null || $this->structureFixed($section)) {
                continue;
            }
            $p = "/sections/{$i}";
            $items = 0;
            $columns = [];
            foreach ((array) ($section['layouts'] ?? []) as $j => $layout) {
                $this->collectEmptyColumns($layout, "{$p}/layouts/{$j}", $items, $columns);
            }
            if ($items === 0 && ! $this->ownContent($section)) {
                $sections[] = ['empty_section', $p, 'This section is empty: add something to it, or remove it.'];
                continue;
            }
            foreach ($columns as $cp) {
                $empty[] = ['empty_column', $cp, 'This column is empty, so it shows as blank space. Add something to it, or remove the column if you don\'t want the space.'];
            }
        }

        return [$sections, $empty];
    }

    /** @param list<string> $columns */
    private function collectEmptyColumns(mixed $layout, string $p, int &$items, array &$columns): void
    {
        if (! PageTree::isLayout($layout)) {
            return;
        }
        foreach ((array) ($layout['columns'] ?? []) as $c => $list) {
            $list = is_array($list) ? $list : [];
            $here = 0;
            foreach ($list as $k => $item) {
                if (PageTree::isLayout($item)) {
                    $this->collectEmptyColumns($item, "{$p}/columns/{$c}/{$k}", $items, $columns);
                    $here++;
                } elseif (PageTree::isComponent($item)) {
                    $items++;
                    $here++;
                }
            }
            if ($here === 0) {
                $columns[] = "{$p}/columns/{$c}";
            }
        }
    }

    /** Does a section hold content of its own (a filled-in text, link, image or picks field)? */
    private function ownContent(array $section): bool
    {
        $shell = $this->set->section((string) ($section['section'] ?? ''));
        $values = is_array($section['fields'] ?? null) ? $section['fields'] : [];
        foreach ($shell?->fields ?? [] as $field) {
            if (in_array($field->type, self::CONTENT_TYPES, true) && ! TreeValidator::isEmpty($values[$field->name] ?? $field->default)) {
                return true;
            }
        }

        return false;
    }

    /** A locked or structured copy of a pattern that exists, or a section of a fixed shell: its structure isn't the editor's. */
    public function structureFixed(array $section): bool
    {
        $shell = $this->set->section((string) ($section['section'] ?? ''));
        if ($shell !== null && $shell->content === 'fixed') {
            return true;
        }
        $name = $section['pattern'] ?? null;
        $pattern = is_string($name) ? $this->pattern($name) : null;
        if ($pattern === null) {
            return false;
        }

        return in_array((string) ($section['lock'] ?? $pattern->lock), [Pattern::LOCKED, Pattern::STRUCTURED], true);
    }

    /**
     * B7: the pointers of components and layouts that were on the page before this save: the same
     * id, and the same component (or the same preset, spans and number of columns for a layout).
     *
     * @return array<string, true>
     */
    private function keptNodes(array $tree, array $previous): array
    {
        $sig = fn (array $e): string => $e['kind'] === 'component'
            ? 'c:' . json_encode($e['node']['type'] ?? null)
            : 'l:' . json_encode([$e['node']['preset'] ?? null, $e['node']['spans'] ?? null, count((array) ($e['node']['columns'] ?? []))]);
        $before = [];
        foreach (PageTree::walk($previous) as $e) {
            if ($e['kind'] !== 'section' && is_string($e['node']['id'] ?? null)) {
                $before[$e['node']['id']] = $sig($e);
            }
        }
        $out = [];
        foreach (PageTree::walk($tree) as $e) {
            $id = $e['node']['id'] ?? null;
            if ($e['kind'] !== 'section' && is_string($id) && ($before[$id] ?? null) === $sig($e)) {
                $out[$e['pointer']] = true;
            }
        }

        return $out;
    }

    /**
     * B9: the pointers of sections that were on the page before this save: the same id and shell.
     *
     * @return array<string, true>
     */
    private function keptSections(array $tree, array $previous): array
    {
        $before = [];
        foreach (PageTree::sections($previous) as $s) {
            if (is_string($s['id'] ?? null)) {
                $before[$s['id']] = $s['section'] ?? null;
            }
        }
        $out = [];
        foreach ((array) ($tree['sections'] ?? []) as $i => $s) {
            $id = is_array($s) ? ($s['id'] ?? null) : null;
            if (is_string($id) && array_key_exists($id, $before) && $before[$id] === ($s['section'] ?? null)) {
                $out["/sections/{$i}"] = true;
            }
        }

        return $out;
    }

    /** What the lock rules refuse, and nothing else (the editor's canvas shows no section a save would refuse for its lock). */
    public const LOCK_CODES = ['locked', 'lock_structure', 'lock_changed', 'pattern_root', 'fixed_structure', 'detach_not_allowed'];

    /**
     * Only the lock rules: locked and structured copies against their pattern, fixed shells,
     * changing a copy's lock and detaching it.
     *
     * @return list<Issue>
     */
    public function lockIssues(array $tree, ?array $previous = null): array
    {
        $raw = array_values(array_filter($this->policy($tree, $previous ?? PageTree::blank()), fn (array $r) => in_array($r[0], self::LOCK_CODES, true)));
        array_push($raw, ...$this->locks($tree));
        array_push($raw, ...$this->fixed($tree));

        return $this->issues($tree, $raw);
    }

    /**
     * @param list<array{0: string, 1: string, 2: string}> $raw
     * @return list<Issue>
     */
    private function issues(array $tree, array $raw): array
    {
        $names = new NodeNames($this->set);
        $out = [];
        $seen = [];
        foreach ($raw as [$code, $pointer, $message]) {
            $key = $code . $pointer . $message;
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = Issue::error($code, $names->describe($tree, $pointer) . ': ' . $message, null, null, $pointer);
        }

        return $out;
    }

    /** New sections: allowed shells and patterns, open sections; copies: lock and detaching. @return list<array{0: string, 1: string, 2: string}> */
    private function policy(array $tree, array $previous): array
    {
        $before = [];
        // Policy applies to what's new: a node counts as kept when its id and its shell (or
        // component) are the same as before.
        foreach (PageTree::walk($previous) as $e) {
            if (is_string($e['node']['id'] ?? null)) {
                $before[$e['node']['id']] = $e['node'];
            }
        }
        $out = [];
        foreach (PageTree::sections($tree) as $i => $section) {
            $p = "/sections/{$i}";
            $id = $section['id'] ?? null;
            $shell = $section['section'] ?? null;
            $old = is_string($id) ? ($before[$id] ?? null) : null;
            $old = $old !== null && ($old['section'] ?? null) === $shell ? $old : null;
            $pattern = $section['pattern'] ?? null;
            if ($old === null) {
                if (is_string($shell) && ! $this->settings->allowsSection($shell)) {
                    $out[] = ['section_not_allowed', "{$p}/section", sprintf('This field doesn\'t allow %s sections (it allows %s).', $shell, implode(', ', (array) $this->settings->sections) ?: 'none')];
                }
                if (is_string($pattern) && ! $this->settings->allowsPattern($pattern)) {
                    $out[] = ['pattern_not_allowed', "{$p}/pattern", sprintf('This field doesn\'t allow the %s pattern.', $pattern)];
                }
                if ($pattern === null && ! $this->settings->openSections) {
                    $out[] = ['open_not_allowed', $p, 'Editors can add sections only from patterns here (the field\'s "Open sections" setting is off).'];
                }
            }
        }
        foreach (PageTree::walk($tree) as $e) {
            $id = $e['node']['id'] ?? null;
            $old = is_string($id) ? ($before[$id] ?? null) : null;
            // The same node: its id, and the same shell or component (a new node may reuse an id).
            $key = $e['kind'] === 'section' ? 'section' : 'type';
            if ($old === null || ! is_string($old['pattern'] ?? null) || ($old[$key] ?? null) !== ($e['node'][$key] ?? null)) {
                continue;
            }
            // B5: a copy whose pattern is gone (a saved pattern deleted) is open: detached in all but name.
            $was = $this->pattern($old['pattern']);
            if ($was === null) {
                continue;
            }
            $oldLock = $old['lock'] ?? $was->lock;
            if (! in_array($oldLock, [Pattern::LOCKED, Pattern::STRUCTURED], true)) {
                continue;
            }
            $node = $e['node'];
            if (($node['pattern'] ?? null) !== $old['pattern']) {
                if (! $this->settings->allowDetach) {
                    $out[] = ['detach_not_allowed', $e['pointer'], sprintf('This is a %s copy of the %s pattern; this field doesn\'t allow detaching it (the "Allow detaching" setting is off).', $oldLock, $old['pattern'])];
                }
            } elseif (($node['lock'] ?? $oldLock) !== $oldLock && $e['kind'] === 'section') {
                $out[] = ['lock_changed', $e['pointer'] . '/lock', sprintf('lock is "%s": it comes from the pattern and can\'t be changed here.', $oldLock)];
            }
        }

        return $out;
    }

    /** Pattern copies against their pattern. @return list<array{0: string, 1: string, 2: string}> */
    private function locks(array $tree): array
    {
        // The grid's presets: a "swap" copy's mirrored layout may use the preset with the reversed spans (B10).
        $rules = new LockRules($this->tokens === null ? null : function (string $ref): string {
            $name = $this->tokens->output($ref, 'name');

            return $name === '' ? $ref : $name;
        }, $this->tokens?->grid());
        $out = [];
        foreach (PageTree::walk($tree) as $e) {
            $node = $e['node'];
            $name = $node['pattern'] ?? null;
            if (! is_string($name) || $e['kind'] === 'layout') {
                continue;
            }
            $pattern = $this->pattern($name);
            if ($pattern === null) {
                continue; // gone from the site: nothing to compare with (verify reports the parts)
            }
            if (isset($node['patternVersion']) && $node['patternVersion'] !== $pattern->version) {
                continue; // an older copy: a later release syncs it
            }
            $lock = $e['kind'] === 'section' ? (string) ($node['lock'] ?? $pattern->lock) : $pattern->lock;
            if ($lock === Pattern::OPEN) {
                continue;
            }
            $wantRoot = $e['kind'] === 'section' ? 'section' : 'content';
            if ($pattern->root !== $wantRoot) {
                $out[] = ['pattern_root', $e['pointer'] . '/pattern', sprintf('The %s pattern holds %s, not %s.', $name, $pattern->root === 'section' ? 'sections' : 'content for a column', $e['kind'] === 'section' ? 'a section' : 'this component')];
                continue;
            }
            $best = null;
            foreach ($pattern->tree as $candidate) {
                if (! is_array($candidate) || ($candidate[$e['kind'] === 'section' ? 'section' : 'type'] ?? null) !== ($node[$e['kind'] === 'section' ? 'section' : 'type'] ?? null)) {
                    continue;
                }
                $diff = $rules->compare(self::strip($node), self::strip($candidate), $lock, $pattern->editable);
                if ($best === null || count($diff) < count($best)) {
                    $best = $diff;
                }
            }
            if ($best === null) {
                $out[] = ['lock_structure', $e['pointer'], sprintf('This %s copy of %s isn\'t one of the pattern\'s parts any more.', $lock, $name)];
                continue;
            }
            foreach ($best as $rel => $message) {
                $out[] = ['locked', $e['pointer'] . $rel, sprintf('A %s copy of %s: this %s', $lock, $name, $message)];
            }
        }

        return $out;
    }

    /** A "fixed" shell's sections keep the shell's layouts: editors fill them in. @return list<array{0: string, 1: string, 2: string}> */
    private function fixed(array $tree): array
    {
        $rules = new LockRules();
        $out = [];
        foreach (PageTree::sections($tree) as $i => $section) {
            $shell = $this->set->section((string) ($section['section'] ?? ''));
            if ($shell === null || $shell->content !== 'fixed' || $shell->tree === null) {
                continue;
            }
            $diff = $rules->structure(self::strip(['layouts' => $section['layouts'] ?? []]), self::strip(['layouts' => $shell->tree]));
            foreach ($diff as $rel => $message) {
                $out[] = ['fixed_structure', "/sections/{$i}" . $rel, sprintf('The %s shell\'s content is fixed: this %s', $shell->name, str_replace('the pattern', 'the shell', $message))];
            }
        }

        return $out;
    }

    private function pattern(string $name): ?Pattern
    {
        foreach ($this->set->patterns() as $p) {
            if ($p->name === $name) {
                return $p;
            }
        }

        return null;
    }

    /** A node without what a page adds (ids, pattern bookkeeping) and without content (fields, query). */
    private static function strip(mixed $node): mixed
    {
        if (! is_array($node)) {
            return $node;
        }
        if (array_is_list($node)) {
            return array_map([self::class, 'strip'], $node);
        }
        $out = [];
        foreach ($node as $k => $v) {
            if (! in_array($k, ['id', 'pattern', 'patternVersion', 'patternSource', 'detachedFrom', 'lock', 'fields', 'query'], true)) {
                $out[$k] = is_array($v) ? self::strip($v) : $v;
            }
        }

        return $out;
    }
}
