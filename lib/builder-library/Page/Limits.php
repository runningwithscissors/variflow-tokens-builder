<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Page;

use BisonDigital\VariflowBuilder\Library\Parts\PartSet;
use BisonDigital\VariflowBuilder\Library\Parts\Pattern;

/**
 * B9: a field's per-page limits (FieldSettings::$limits, $maxSections): the most of a component or
 * section shell on a page (1: only once), and the most sections. CMS-neutral (no EE calls), so
 * Builder for Craft counts the same way; the settings form and storage are each platform's glue.
 *
 * Counting is over the whole page in reading order (sections top to bottom; in a section its
 * layouts, each layout's columns left to right, a column's items top to bottom, a container's
 * children after it), pattern copies included: a copy counts by what it holds. A layout is never
 * limited.
 *
 * Existing content is never removed by a tighter limit (as B7's restrictions): a page over a limit
 * keeps everything and renders as before. The extras, those after the first N in reading order,
 * are `limit_exceeded` (or `sections_exceeded`): content problems that follow the field's
 * SavePolicy, each with Remove. An extra that's new in this save is `new_limit_exceeded` /
 * `new_sections_exceeded`: integrity, always refused. When a page holds both kept and new nodes of
 * a limited name, the new ones are the extras first, so adding one can't push a kept one out.
 */
final class Limits
{
    public const EXCEEDED = 'limit_exceeded';
    public const SECTIONS = 'sections_exceeded';
    public const NEW_EXCEEDED = 'new_limit_exceeded';
    public const NEW_SECTIONS = 'new_sections_exceeded';

    public const CODES = [self::EXCEEDED, self::SECTIONS, self::NEW_EXCEEDED, self::NEW_SECTIONS];

    /** The words every over-limit message starts with (the editor marks the node with them). */
    public const OVER = 'Over this field\'s limit';

    /**
     * Every limitable node in reading order: sections (by shell) and components (by type), with
     * their pointers and ids.
     *
     * @return list<array{kind: string, name: string, pointer: string, id: ?string}>
     */
    public static function occurrences(array $tree): array
    {
        $out = [];
        foreach (PageTree::walk($tree) as $e) {
            if ($e['kind'] === 'layout') {
                continue;
            }
            $name = $e['kind'] === 'section' ? ($e['node']['section'] ?? null) : ($e['node']['type'] ?? null);
            if (! is_string($name)) {
                continue;
            }
            $id = $e['node']['id'] ?? null;
            $out[] = ['kind' => $e['kind'], 'name' => $name, 'pointer' => $e['pointer'], 'id' => is_string($id) ? $id : null];
        }

        return $out;
    }

    /**
     * How many of each part a page holds ("section:hero", "component:quote") and its sections
     * ("sections").
     *
     * @return array<string, int>
     */
    public static function counts(array $tree): array
    {
        $out = ['sections' => count(PageTree::sections($tree))];
        foreach (self::occurrences($tree) as $o) {
            $key = $o['kind'] . ':' . $o['name'];
            $out[$key] = ($out[$key] ?? 0) + 1;
        }

        return $out;
    }

    /**
     * The same for nodes about to be added: $root "section" (a list of sections) or "item" /
     * "content" (what a column holds).
     *
     * @param list<mixed> $nodes
     * @return array<string, int>
     */
    public static function countNodes(array $nodes, string $root): array
    {
        $tree = $root === 'section'
            ? ['v' => PageTree::VERSION, 'sections' => array_values(array_filter($nodes, 'is_array'))]
            : ['v' => PageTree::VERSION, 'sections' => [['layouts' => [['preset' => '', 'columns' => [array_values($nodes)]]]]]];
        $counts = self::counts($tree);
        if ($root !== 'section') {
            // The stand-in section holding the items isn't one.
            $counts['sections'] = 0;
        }

        return $counts;
    }

    /** The counts limited by this field, of a pattern's tree. @return array<string, int> */
    public static function holds(FieldSettings $s, Pattern $p): array
    {
        $out = [];
        foreach (self::countNodes($p->tree, $p->root) as $key => $n) {
            if ($n > 0 && self::limitFor($s, $key) !== null) {
                $out[$key] = $n;
            }
        }

        return $out;
    }

    /** The limit for a count key ("section:hero", "component:quote", "sections"), or null. */
    public static function limitFor(FieldSettings $s, string $key): ?int
    {
        if ($key === 'sections') {
            return $s->maxSections;
        }
        return $s->limitOf($key);
    }

    /**
     * The extras per limited name: the nodes past the limit, in reading order ("component:hero" =>
     * [{pointer, id}…]; "sections" for the most sections).
     *
     * @return array<string, list<array{pointer: string, id: ?string}>>
     */
    public static function over(FieldSettings $s, array $tree): array
    {
        $out = [];
        foreach (self::inPage($s, $tree) as $f) {
            $key = $f['code'] === self::SECTIONS ? 'sections' : $f['kind'] . ':' . $f['name'];
            $out[$key][] = ['pointer' => $f['pointer'], 'id' => $f['id']];
        }

        return $out;
    }

    /**
     * The page's extras: {code, pointer, id, kind, name, max}. With $kept (the pointers of nodes on
     * the page before this save; PageValidator's), extras are taken from the new nodes first (the
     * last of them first) and those get the NEW_ codes; without it, every node counts as kept.
     *
     * @param array<string, true>|null $kept
     * @return list<array{code: string, pointer: string, id: ?string, kind: string, name: string, max: int}>
     */
    public static function inPage(FieldSettings $s, array $tree, ?array $kept = null): array
    {
        if (! $s->limitsAnything()) {
            return [];
        }
        $groups = [];
        foreach (self::occurrences($tree) as $o) {
            if ($s->limitOf($o['kind'] . ':' . $o['name']) !== null) {
                $groups[$o['kind'] . ':' . $o['name']][] = $o;
            }
        }
        $out = [];
        foreach ($groups as $list) {
            $max = (int) $s->limitOf($list[0]['kind'] . ':' . $list[0]['name']);
            foreach (self::extras($list, $max, $kept) as [$o, $new]) {
                $out[] = ['code' => $new ? self::NEW_EXCEEDED : self::EXCEEDED, 'pointer' => $o['pointer'], 'id' => $o['id'], 'kind' => $o['kind'], 'name' => $o['name'], 'max' => $max];
            }
        }
        if ($s->maxSections !== null) {
            $sections = [];
            foreach ((array) ($tree['sections'] ?? []) as $i => $section) {
                if (! is_array($section) || ($section !== [] && array_is_list($section))) {
                    continue;
                }
                $sections[] = ['kind' => 'section', 'name' => is_string($section['section'] ?? null) ? $section['section'] : '', 'pointer' => "/sections/{$i}", 'id' => is_string($section['id'] ?? null) ? $section['id'] : null];
            }
            foreach (self::extras($sections, $s->maxSections, $kept) as [$o, $new]) {
                $out[] = ['code' => $new ? self::NEW_SECTIONS : self::SECTIONS, 'pointer' => $o['pointer'], 'id' => $o['id'], 'kind' => 'section', 'name' => $o['name'], 'max' => $s->maxSections];
            }
        }
        // Reading order across names (pointers compared segment by segment).
        usort($out, fn (array $a, array $b) => self::order($a['pointer'], $b['pointer']) ?: strcmp($a['code'], $b['code']));

        return $out;
    }

    /**
     * The extras of one name's nodes (in reading order): the new ones first, from the last, then
     * the kept ones past the limit in reading order. [[node, isNew]…].
     *
     * @param list<array{pointer: string}> $list
     * @param array<string, true>|null $kept
     * @return list<array{0: array<string, mixed>, 1: bool}>
     */
    private static function extras(array $list, int $max, ?array $kept): array
    {
        $excess = count($list) - $max;
        if ($excess <= 0) {
            return [];
        }
        $new = $kept === null ? [] : array_values(array_filter($list, fn (array $o) => ! isset($kept[$o['pointer']])));
        $out = [];
        foreach (array_reverse($new) as $o) {
            if (count($out) === $excess) {
                break;
            }
            $out[$o['pointer']] = [$o, true];
        }
        $old = array_values(array_filter($list, fn (array $o) => $kept === null || isset($kept[$o['pointer']])));
        $left = $excess - count($out);
        // The kept ones past what's left of the limit, in reading order.
        foreach (array_slice($old, max(0, count($old) - $left)) as $o) {
            $out[$o['pointer']] = [$o, false];
        }

        return array_values($out);
    }

    /** Compare two JSON pointers in reading order (numbers as numbers). */
    public static function order(string $a, string $b): int
    {
        $x = explode('/', $a);
        $y = explode('/', $b);
        for ($i = 0; $i < min(count($x), count($y)); $i++) {
            if ($x[$i] === $y[$i]) {
                continue;
            }
            if (ctype_digit($x[$i]) && ctype_digit($y[$i])) {
                return (int) $x[$i] <=> (int) $y[$i];
            }
            // In a section, its own fields come before its layouts; a component's before its children.
            return strcmp($x[$i], $y[$i]);
        }

        return count($x) <=> count($y);
    }

    /**
     * What an extra's problem says: "Over this field's limit: 1 Hero per page." / "Over this
     * field's limit: Quote, at most 2 per page." / "Over this field's limit: 3 sections per page."
     *
     * @param array{code: string, kind: string, name: string, max: int} $found
     */
    public static function message(array $found, ?PartSet $set = null): string
    {
        if (in_array($found['code'], [self::SECTIONS, self::NEW_SECTIONS], true)) {
            return sprintf('%s: %d section%s per page.', self::OVER, $found['max'], $found['max'] === 1 ? '' : 's');
        }
        $label = self::label($found['kind'], $found['name'], $set);

        return $found['max'] === 1
            ? sprintf('%s: 1 %s per page.', self::OVER, $label)
            : sprintf('%s: %s, at most %d per page.', self::OVER, $label, $found['max']);
    }

    /**
     * Why adding $nodes ($root "section" or "item") to the page would break a limit, or null. Moving
     * a node isn't adding: callers pass only what's new.
     *
     * @param list<mixed> $nodes
     */
    public static function wouldExceed(FieldSettings $s, array $tree, array $nodes, string $root, ?PartSet $set = null, bool $pattern = false): ?string
    {
        if (! $s->limitsAnything()) {
            return null;
        }
        $page = self::counts($tree);
        // A part's own limit first ("only 1 Hero"), then the sections total: the specific reason.
        foreach (self::partsFirst(self::countNodes($nodes, $root)) as $key => $n) {
            $max = self::limitFor($s, $key);
            if ($n < 1 || $max === null || ($page[$key] ?? 0) + $n <= $max) {
                continue;
            }

            return self::reason($key, $max, $page[$key] ?? 0, $n, $set, $pattern);
        }

        return null;
    }

    /**
     * Why a pattern can never be added in this field (it holds more of a part, or more sections,
     * than the field allows on a page), or null. The settings form won't tick it; the editor
     * greys it out.
     */
    public static function patternReason(FieldSettings $s, Pattern $p, ?PartSet $set = null): ?string
    {
        if (! $s->limitsAnything()) {
            return null;
        }
        foreach (self::partsFirst(self::holds($s, $p)) as $key => $n) {
            $max = (int) self::limitFor($s, $key);
            if ($n > $max) {
                return $key === 'sections'
                    ? sprintf('It holds %d sections, and this field allows at most %d per page.', $n, $max)
                    : sprintf('It holds %d %s, and this field allows at most %d per page.', $n, self::label(...explode(':', $key, 2), set: $set), $max);
            }
        }

        return null;
    }

    /** @param array<string, int> $counts @return array<string, int> the same, "sections" last */
    private static function partsFirst(array $counts): array
    {
        if (array_key_exists('sections', $counts)) {
            $n = $counts['sections'];
            unset($counts['sections']);
            $counts['sections'] = $n;
        }

        return $counts;
    }

    private static function reason(string $key, int $max, int $have, int $adding, ?PartSet $set, bool $pattern): string
    {
        if ($key === 'sections') {
            return $pattern && $have < $max
                ? sprintf('It adds %d sections, and this field allows at most %d per page (this page has %d).', $adding, $max, $have)
                : sprintf('This field allows at most %d section%s per page, and this page has %d.', $max, $max === 1 ? '' : 's', $have);
        }
        $label = self::label(...explode(':', $key, 2), set: $set);
        if ($pattern && $have < $max) {
            return sprintf('It holds %d %s, and this field allows at most %d per page (this page has %d).', $adding, $label, $max, $have);
        }

        return $max === 1
            ? sprintf('This field allows only 1 %s per page, and this page has it.', $label)
            : sprintf('This field allows at most %d %s per page, and this page has %d.', $max, $label, $have);
    }

    private static function label(string $kind, string $name, ?PartSet $set = null): string
    {
        $part = $kind === 'section' ? $set?->section($name) : $set?->component($name);

        return $part?->label ?? $name;
    }
}
