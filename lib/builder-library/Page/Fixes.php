<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Page;

use BisonDigital\VariflowBuilder\Library\Parts\ContentLookup;
use BisonDigital\VariflowBuilder\Library\Parts\Issue;
use BisonDigital\VariflowBuilder\Library\Parts\PartSet;
use BisonDigital\VariflowBuilder\Library\Parts\Picks;
use BisonDigital\VariflowBuilder\Library\Parts\TreeValidator;

/**
 * B6a: the publish check's one-click fixes. The server says which problem has a fix and what it
 * is (so a fix is never offered where a save would refuse it); the editor applies it as one
 * named edit (components/src/builder/fixes.js, which mirrors apply() here). A fix is a small
 * description, not a tree:
 *
 *   remove_column   {layout, column, preset, spans?, how, to?}: the empty column goes and the
 *                   layout takes `preset` (`spans` with "custom"). `how` says which way: "equal"
 *                   (an equal layout drops to the grid's equal preset with one column fewer: 4/4/4
 *                   → 6/6) or "neighbour" (the column's span goes to column `to`: 8/4 → full,
 *                   custom 3/6/3 → 9/3, custom only where the shell takes any preset and the field's
 *                   column dividers allow any column)
 *   remove_layout   {layout}: a one-column layout with nothing in it goes
 *   remove_section  {section}: an empty section goes
 *   remove_entries  {node, field, ids}: the picks that can't be shown any more go
 *   trim            {node, field, max}: plain text cut to its maxLength
 *   remove_node     {node}: B7: a component or layout the field doesn't allow goes (with what it
 *                   holds). Inside a locked or structured content copy, the copy goes as a whole;
 *                   inside a locked or structured section copy or a fixed shell, the section
 *                   (remove_section): editors can't take a part out of those
 *   merge_columns   {layout, preset}: a section's own multi-column layout the field doesn't allow,
 *                   holding only components, becomes the one-column `preset` with its columns'
 *                   items in reading order (column 1's, then column 2's…), so nothing is lost.
 *                   Offered instead of remove_node where the field and the shell take that preset
 *
 * B9: an extra past a field's per-page limit (limit_exceeded, sections_exceeded) is removed with
 * remove_section (a section) or remove_node (a component, or the copy or section it's in), so no
 * new kind of fix: fixes.js applies them already.
 *
 * Problems without a fix are "Select it" in the editor. Fixes only ever remove, shorten or merge,
 * so a fixed tree is a tree the field takes (the tests validate every fix's result).
 */
final class Fixes
{
    private const EPSILON = 0.0001;

    /** @var array<string, list<int>> preset name => spans */
    private array $presets = [];
    /** @var array<string, int> */
    private array $minSlots = [];
    private int $columns;
    private int $minSpan;

    /** @param array<string, mixed>|null $grid the live build's grid (TokenSource::grid()) */
    public function __construct(
        private readonly PartSet $set,
        private readonly FieldSettings $settings,
        ?array $grid,
        private readonly ?ContentLookup $content = null,
    ) {
        $this->columns = max(1, (int) ($grid['columns'] ?? 12));
        $this->minSpan = max(1, (int) ($grid['minSpan'] ?? 1));
        foreach ((array) ($grid['presets'] ?? []) as $p) {
            $this->presets[(string) $p['name']] = array_values(array_map('intval', (array) $p['spans']));
            $this->minSlots[(string) $p['name']] = (int) ($p['minSlot'] ?? 0);
        }
    }

    /**
     * The fix for one of the page's problems, or null ("Select it").
     *
     * @param array<string, mixed> $tree
     * @return array<string, mixed>|null
     */
    public function fixFor(array $tree, Issue $issue): ?array
    {
        $pointer = (string) $issue->pointer;

        return match ($issue->code) {
            'empty_section' => $this->section($tree, $pointer),
            'empty_column' => $this->column($tree, $pointer),
            'entry_unavailable' => $this->entries($tree, $pointer),
            'too_long' => $this->trim($tree, $pointer),
            Restrictions::LAYOUT, Restrictions::NEW_LAYOUT => $this->merge($tree, $pointer) ?? $this->notAllowed($tree, $pointer),
            Restrictions::COMPONENT, Restrictions::NEW_COMPONENT => $this->notAllowed($tree, $pointer),
            // B9: an extra past a per-page limit goes: a section as a whole, a component as B7's do.
            Limits::EXCEEDED, Limits::NEW_EXCEEDED => preg_match('#^/sections/\d+$#', $pointer) === 1 ? $this->section($tree, $pointer) : $this->notAllowed($tree, $pointer),
            Limits::SECTIONS, Limits::NEW_SECTIONS => $this->section($tree, $pointer),
            default => null,
        };
    }

    /** @return array<string, mixed>|null */
    private function section(array $tree, string $pointer): ?array
    {
        $node = PageTree::at($tree, $pointer);

        return is_array($node) && is_string($node['id'] ?? null) ? ['fix' => 'remove_section', 'section' => $node['id']] : null;
    }

    /**
     * B7: Remove for a part the field doesn't allow: the node, or the copy or section it can't be
     * taken out of.
     *
     * @return array<string, mixed>|null
     */
    private function notAllowed(array $tree, string $pointer): ?array
    {
        $node = PageTree::at($tree, $pointer);
        if (! is_array($node) || ! is_string($node['id'] ?? null) || preg_match('#^/sections/\d+#', $pointer, $m) !== 1) {
            return null;
        }
        $section = PageTree::at($tree, $m[0]);
        if (! is_array($section)) {
            return null;
        }
        if ((new PageValidator($this->set, $this->settings))->structureFixed($section)) {
            return is_string($section['id'] ?? null) ? ['fix' => 'remove_section', 'section' => $section['id']] : null;
        }
        // The outermost locked or structured content copy the node is in (or is).
        $segments = array_slice(explode('/', $pointer), 3);
        $at = $m[0];
        $target = $node;
        $patterns = [];
        foreach ($this->set->patterns() as $p) {
            $patterns[$p->name] = $p->lock;
        }
        foreach ($segments as $segment) {
            $at .= '/' . $segment;
            $n = PageTree::at($tree, $at);
            if (PageTree::isComponent($n) && is_string($n['pattern'] ?? null) && in_array($patterns[$n['pattern']] ?? null, ['locked', 'structured'], true) && is_string($n['id'] ?? null)) {
                $target = $n;
                break;
            }
        }

        return ['fix' => 'remove_node', 'node' => $target['id']];
    }

    /**
     * Merge into one column, for a section's own multi-column layout the field doesn't allow
     * (single-column mode, or "Only these" without its preset): only when it holds nothing but
     * components, isn't in a fixed or locked section, and a one-column preset is allowed by the
     * field and the shell and fits. Otherwise null (Remove).
     *
     * @return array<string, mixed>|null
     */
    private function merge(array $tree, string $pointer): ?array
    {
        if (preg_match('#^(/sections/\d+)/layouts/\d+$#', $pointer, $m) !== 1) {
            return null;
        }
        $layout = PageTree::at($tree, $pointer);
        $section = PageTree::at($tree, $m[1]);
        if (! PageTree::isLayout($layout) || ! is_string($layout['id'] ?? null) || ! is_array($section)) {
            return null;
        }
        $columns = array_values((array) ($layout['columns'] ?? []));
        if (count($columns) < 2) {
            return null;
        }
        foreach ($columns as $items) {
            foreach ((array) $items as $item) {
                if (! PageTree::isComponent($item)) {
                    return null;
                }
            }
        }
        if ((new PageValidator($this->set, $this->settings))->structureFixed($section)) {
            return null;
        }
        $shell = $this->set->section((string) ($section['section'] ?? ''));
        foreach ($this->presets as $name => $spans) {
            if (count($spans) === 1 && $this->settings->allowsLayout($name, 1, 1)
                && ($shell?->presets === null || in_array($name, $shell->presets, true))
                && ($this->minSlots[$name] ?? PHP_INT_MAX) <= $this->columns + self::EPSILON) {
                return ['fix' => 'merge_columns', 'layout' => $layout['id'], 'preset' => $name];
            }
        }

        return null;
    }

    /** @return array<string, mixed>|null */
    private function column(array $tree, string $pointer): ?array
    {
        if (preg_match('#^(.*)/columns/(\d+)$#', $pointer, $m) !== 1) {
            return null;
        }
        $layout = PageTree::at($tree, $m[1]);
        $c = (int) $m[2];
        if (! PageTree::isLayout($layout) || ! is_string($layout['id'] ?? null)) {
            return null;
        }
        $section = PageTree::at($tree, (string) preg_replace('#^(/sections/\d+).*$#', '$1', $pointer));
        if (! is_array($section) || (new PageValidator($this->set, $this->settings))->structureFixed($section)) {
            return null;
        }
        $n = count((array) ($layout['columns'] ?? []));
        if ($n <= 1) {
            return ['fix' => 'remove_layout', 'layout' => $layout['id']];
        }
        [$slot, $depth] = $this->place($tree, $m[1]);
        $shell = $depth === 1 ? $this->set->section((string) ($section['section'] ?? '')) : null;
        $allowed = fn (string $name) => $shell?->presets === null || in_array($name, $shell->presets, true);
        $fits = fn (string $name) => ($this->minSlots[$name] ?? PHP_INT_MAX) <= $slot + self::EPSILON;
        $spans = $this->spansOf($layout);
        if ($spans === null || count($spans) !== $n) {
            return null;
        }

        // An equal layout drops to the grid's equal preset with one column fewer (4/4/4 → 6/6).
        if (count(array_unique($spans)) === 1) {
            foreach ($this->presets as $name => $s) {
                if (count($s) === $n - 1 && count(array_unique($s)) === 1 && $allowed($name) && $fits($name)) {
                    return ['fix' => 'remove_column', 'layout' => $layout['id'], 'column' => $c, 'preset' => $name, 'how' => 'equal'];
                }
            }
        }
        // Otherwise the column's span goes to its neighbour (the one before it, or after the first).
        $to = $c > 0 ? $c - 1 : 1;
        $next = $spans;
        $next[$to] += $spans[$c];
        array_splice($next, $c, 1);
        foreach ($this->presets as $name => $s) {
            if ($s === $next && $allowed($name) && $fits($name)) {
                return ['fix' => 'remove_column', 'layout' => $layout['id'], 'column' => $c, 'preset' => $name, 'how' => 'neighbour', 'to' => $to > $c ? $to - 1 : $to];
            }
        }
        $customOk = count($next) >= 2 && $shell?->presets === null && $this->settings->dividers === 'any'
            && (int) ceil($this->minSpan * $this->columns / max(1, min($next)) - self::EPSILON) <= $slot + self::EPSILON;

        return $customOk ? ['fix' => 'remove_column', 'layout' => $layout['id'], 'column' => $c, 'preset' => TreeValidator::CUSTOM, 'spans' => $next, 'how' => 'neighbour', 'to' => $to > $c ? $to - 1 : $to] : null;
    }

    /** @return array<string, mixed>|null */
    private function entries(array $tree, string $pointer): ?array
    {
        [$node, $field, $value] = $this->field($tree, $pointer);
        if ($node === null || $field === null || $field->type !== 'entries' || $this->content === null || Picks::shapeProblem($field, $value) !== null) {
            return null;
        }
        $ids = Picks::ids($value);
        $facts = $this->content->entryFacts($ids);
        $gone = [];
        foreach ($ids as $id) {
            $why = Picks::why($facts[$id] ?? null, $field, $this->content->siteId(), time());
            // A switched-off pick (closed, scheduled, expired) stays: it comes back when the entry does.
            if ($why !== null && ! Picks::switchedOff($why)) {
                $gone[] = $id;
            }
        }

        return $gone === [] ? null : ['fix' => 'remove_entries', 'node' => $node['id'], 'field' => $field->name, 'ids' => $gone];
    }

    /** @return array<string, mixed>|null */
    private function trim(array $tree, string $pointer): ?array
    {
        [$node, $field, $value] = $this->field($tree, $pointer);
        $max = $field?->options['maxLength'] ?? null;
        // Plain text only: cutting rich text could cut a tag in half.
        if ($node === null || ! in_array($field?->type, ['text', 'textarea', 'url'], true) || ! is_int($max) || ! is_string($value) || mb_strlen($value) <= $max) {
            return null;
        }

        return ['fix' => 'trim', 'node' => $node['id'], 'field' => $field->name, 'max' => $max];
    }

    /**
     * The node, its part's field and the value a `/…/fields/<name>` pointer names.
     *
     * @return array{0: array<string, mixed>|null, 1: \BisonDigital\VariflowBuilder\Library\Parts\Field|null, 2: mixed}
     */
    private function field(array $tree, string $pointer): array
    {
        if (preg_match('#^(.*)/fields/([a-z][a-z0-9_]*)$#', $pointer, $m) !== 1) {
            return [null, null, null];
        }
        $node = PageTree::at($tree, $m[1]);
        if (! is_array($node) || ! is_string($node['id'] ?? null)) {
            return [null, null, null];
        }
        $part = PageTree::isComponent($node) ? $this->set->component((string) $node['type']) : $this->set->section((string) ($node['section'] ?? ''));

        return [$node, $part?->field($m[2]), $node['fields'][$m[2]] ?? null];
    }

    /** @return list<int>|null */
    private function spansOf(array $layout): ?array
    {
        $preset = (string) ($layout['preset'] ?? '');
        if ($preset === TreeValidator::CUSTOM) {
            return is_array($layout['spans'] ?? null) ? array_values(array_map('intval', $layout['spans'])) : null;
        }

        return $this->presets[$preset] ?? null;
    }

    /**
     * A layout's slot (page columns) and depth (a section's own layouts are 1), from the presets
     * it's nested in, as the renderer works them out (Render\Spans).
     *
     * @return array{0: float, 1: int}
     */
    private function place(array $tree, string $pointer): array
    {
        $segments = array_slice(explode('/', $pointer), 1);
        $slot = (float) $this->columns;
        $depth = 0;
        $node = $tree;
        for ($i = 0; $i < count($segments); $i++) {
            $node = $node[$segments[$i]] ?? null;
            if (! is_array($node)) {
                break;
            }
            if (PageTree::isLayout($node) && $i < count($segments) - 1) {
                // Into one of its columns: /columns/<c>.
                $c = (int) ($segments[$i + 2] ?? 0);
                $spans = $this->spansOf($node);
                $slot = $spans !== null && isset($spans[$c]) ? $slot * $spans[$c] / $this->columns : $slot;
            }
            if (PageTree::isLayout($node)) {
                $depth++;
            }
        }

        return [$slot, $depth];
    }

    /**
     * The tree with a fix applied (the editor's fixes.js does the same). Throws when the fix
     * doesn't apply to this tree.
     *
     * @param array<string, mixed> $tree
     * @param array<string, mixed> $fix
     * @return array<string, mixed>
     */
    public static function apply(array $tree, array $fix): array
    {
        $done = false;
        $kind = (string) ($fix['fix'] ?? '');
        if ($kind === 'remove_section') {
            $before = count($tree['sections'] ?? []);
            $tree['sections'] = array_values(array_filter((array) ($tree['sections'] ?? []), fn ($s) => ! is_array($s) || ($s['id'] ?? null) !== $fix['section']));
            if (count($tree['sections']) === $before) {
                throw new \InvalidArgumentException('No such section.');
            }

            return $tree;
        }
        $visit = function (array $node) use (&$visit, $fix, $kind, &$done): ?array {
            $id = $node['id'] ?? null;
            if ($kind === 'remove_node' && $id === $fix['node'] && ! array_key_exists('section', $node)) {
                $done = true;

                return null;
            }
            if ($kind === 'remove_layout' && PageTree::isLayout($node) && $id === $fix['layout']) {
                $done = true;

                return null;
            }
            if ($kind === 'merge_columns' && PageTree::isLayout($node) && $id === $fix['layout']) {
                $items = [];
                foreach ((array) ($node['columns'] ?? []) as $column) {
                    array_push($items, ...array_values((array) $column));
                }
                $node['preset'] = (string) $fix['preset'];
                $node['columns'] = [$items];
                unset($node['spans'], $node['order']);
                $done = true;
            }
            if ($kind === 'remove_column' && PageTree::isLayout($node) && $id === $fix['layout']) {
                $columns = array_values((array) ($node['columns'] ?? []));
                $c = (int) $fix['column'];
                if (! isset($columns[$c]) || $columns[$c] !== []) {
                    throw new \InvalidArgumentException('That column isn\'t empty.');
                }
                array_splice($columns, $c, 1);
                $node['columns'] = $columns;
                $node['preset'] = (string) $fix['preset'];
                unset($node['spans']);
                if ($fix['preset'] === TreeValidator::CUSTOM) {
                    $node['spans'] = array_values(array_map('intval', (array) $fix['spans']));
                    // Keep the key order a custom layout has (id, preset, spans, columns, …).
                    $node = ['id' => $node['id'], 'preset' => $node['preset'], 'spans' => $node['spans']] + $node;
                }
                if (count($columns) < 2) {
                    unset($node['order']);
                }
                $done = true;
            }
            if (in_array($kind, ['remove_entries', 'trim'], true) && $id === $fix['node'] && array_key_exists((string) $fix['field'], (array) ($node['fields'] ?? []))) {
                $v = $node['fields'][$fix['field']];
                $node['fields'][$fix['field']] = $kind === 'trim'
                    ? mb_substr((string) $v, 0, (int) $fix['max'])
                    : array_values(array_filter((array) $v, fn ($x) => ! in_array($x, (array) $fix['ids'], true)));
                $done = true;
            }
            foreach (['layouts', 'children'] as $key) {
                if (is_array($node[$key] ?? null)) {
                    $node[$key] = array_values(array_filter(array_map(fn ($n) => is_array($n) ? $visit($n) : $n, $node[$key]), fn ($n) => $n !== null));
                }
            }
            if (PageTree::isLayout($node)) {
                foreach ((array) ($node['columns'] ?? []) as $c => $items) {
                    $node['columns'][$c] = array_values(array_filter(array_map(fn ($n) => is_array($n) ? $visit($n) : $n, (array) $items), fn ($n) => $n !== null));
                }
            }

            return $node;
        };
        foreach ((array) ($tree['sections'] ?? []) as $i => $section) {
            if (is_array($section)) {
                $tree['sections'][$i] = $visit($section);
            }
        }
        if (! $done) {
            throw new \InvalidArgumentException('That fix doesn\'t apply to this page.');
        }

        return $tree;
    }
}
