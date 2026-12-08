<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Page;

use BisonDigital\VariflowBuilder\Library\Parts\PartSet;
use BisonDigital\VariflowBuilder\Library\Parts\Pattern;
use BisonDigital\VariflowBuilder\Library\Parts\Section;

/**
 * B7: what a field's component and layout allow-lists (FieldSettings::$components, $layouts) mean
 * for a page, a pattern and a section shell. CMS-neutral (no EE calls), so Builder for Craft uses
 * the same rules; the settings form and storage are each platform's glue.
 *
 *   a component   allowed when the field lists it (or lists none: null = all)
 *   a layout      any preset when $layouts is null; only the listed presets when it's a list;
 *                 in single-column mode ([]) only a section's own one-column layouts, and no
 *                 layout inside a column (so nothing nests and there are no dividers)
 *
 * Existing content is never removed by a tighter setting: a page holding a part the field no
 * longer allows still renders, and its editor shows it "Not allowed in this field" with Remove.
 * TreeValidator reports those (component_not_allowed, layout_not_allowed, content problems that
 * follow the field's SavePolicy); what's new in a save is refused (PageValidator).
 */
final class Restrictions
{
    public const COMPONENT = 'component_not_allowed';
    public const LAYOUT = 'layout_not_allowed';

    /** B7: a disallowed node that's new in this save: integrity, always refused (SavePolicy). */
    public const NEW_COMPONENT = 'new_component_not_allowed';
    public const NEW_LAYOUT = 'new_layout_not_allowed';

    public const CODES = [self::COMPONENT, self::LAYOUT, self::NEW_COMPONENT, self::NEW_LAYOUT];

    /** The words every "not allowed" message starts with (the editor shows them on the node). */
    public const NOT_ALLOWED = 'Not allowed in this field';

    /**
     * The disallowed nodes in a page: {code, pointer, kind (component or layout), name (its type
     * or preset), depth (a layout's), columns (a layout's)}. A disallowed layout's insides are
     * still checked (each may be removed on its own).
     *
     * @param array<string, mixed> $tree
     * @return list<array{code: string, pointer: string, kind: string, name: string, depth: int, columns: int}>
     */
    public static function inPage(FieldSettings $settings, array $tree): array
    {
        if (! $settings->restricts()) {
            return [];
        }
        $out = [];
        foreach ((array) ($tree['sections'] ?? []) as $i => $section) {
            if (! is_array($section) || ! is_array($section['layouts'] ?? null)) {
                continue;
            }
            foreach ($section['layouts'] as $j => $layout) {
                self::item($settings, $layout, "/sections/{$i}/layouts/{$j}", 1, $out);
            }
        }

        return $out;
    }

    /**
     * The disallowed nodes in a pattern's tree (pointers into it, "/tree/…"). A content pattern's
     * items sit in a column, so a layout among them is at least 2 deep.
     *
     * @return list<array{code: string, pointer: string, kind: string, name: string, depth: int, columns: int}>
     */
    public static function inPattern(FieldSettings $settings, Pattern $pattern): array
    {
        return self::inTree($settings, $pattern->root, $pattern->tree);
    }

    /**
     * The same for a pattern-shaped tree: $root "section" (a list of sections) or "content" (what a
     * column holds). Save as pattern's selection is one.
     *
     * @param list<mixed> $tree
     * @return list<array{code: string, pointer: string, kind: string, name: string, depth: int, columns: int}>
     */
    public static function inTree(FieldSettings $settings, string $root, array $tree): array
    {
        if (! $settings->restricts()) {
            return [];
        }
        $out = [];
        foreach ($tree as $i => $node) {
            if (! is_array($node)) {
                continue;
            }
            if ($root === 'section') {
                foreach ((array) ($node['layouts'] ?? []) as $j => $layout) {
                    self::item($settings, $layout, "/tree/{$i}/layouts/{$j}", 1, $out);
                }
            } else {
                self::item($settings, $node, "/tree/{$i}", 2, $out);
            }
        }

        return $out;
    }

    /** @param list<array<string, mixed>> $out */
    private static function item(FieldSettings $s, mixed $node, string $p, int $depth, array &$out): void
    {
        if (! is_array($node) || ($node !== [] && array_is_list($node))) {
            return;
        }
        if (PageTree::isLayout($node)) {
            $preset = is_string($node['preset'] ?? null) ? $node['preset'] : '';
            $columns = is_array($node['columns'] ?? null) ? $node['columns'] : [];
            if (! $s->allowsLayout($preset, $depth, count($columns))) {
                $out[] = ['code' => self::LAYOUT, 'pointer' => $p, 'kind' => 'layout', 'name' => $preset, 'depth' => $depth, 'columns' => count($columns)];
            }
            foreach ($columns as $c => $items) {
                foreach (is_array($items) ? $items : [] as $k => $item) {
                    self::item($s, $item, "{$p}/columns/{$c}/{$k}", $depth + 1, $out);
                }
            }

            return;
        }
        if (! PageTree::isComponent($node)) {
            return;
        }
        $type = is_string($node['type']) ? $node['type'] : '';
        if (! $s->allowsComponent($type)) {
            $out[] = ['code' => self::COMPONENT, 'pointer' => $p, 'kind' => 'component', 'name' => $type, 'depth' => $depth, 'columns' => 0];
        }
        foreach ((array) ($node['children'] ?? []) as $n => $child) {
            // A container's children share its column: the same layout depth.
            self::item($s, $child, "{$p}/children/{$n}", $depth, $out);
        }
    }

    /**
     * A node's problem in words, after NOT_ALLOWED: "the Video component", "an 8/4 layout: content
     * stacks in one column here", "a Halves layout: this field allows Full width and Three across".
     *
     * @param array{kind: string, name: string, depth: int, columns: int} $found
     * @param array<string, string> $presetLabels preset name => label (the grid's), when known
     */
    public static function message(FieldSettings $settings, array $found, ?PartSet $set = null, array $presetLabels = []): string
    {
        if ($found['kind'] === 'component') {
            $label = $set?->component($found['name'])?->label ?? $found['name'];

            return sprintf('%s: the %s component.', self::NOT_ALLOWED, $label);
        }
        $name = $presetLabels[$found['name']] ?? $found['name'];
        $what = $found['name'] === 'custom' ? 'a layout with custom column widths' : sprintf('%s %s layout', preg_match('/^[aeiou8]/i', $name) === 1 ? 'an' : 'a', $name);
        if ($settings->singleColumn()) {
            return sprintf('%s: %s. Content stacks in one column here, so there are no %s.', self::NOT_ALLOWED, $what, $found['depth'] > 1 ? 'layouts inside a column' : 'multi-column layouts');
        }
        $allowed = array_map(fn (string $p) => $presetLabels[$p] ?? $p, (array) $settings->layouts);

        return sprintf('%s: %s. This field allows %s.', self::NOT_ALLOWED, $what, $allowed === [] ? 'no layouts' : self::list($allowed));
    }

    /**
     * Why a pattern can't be inserted in this field (it holds a disallowed component or layout), or
     * null. The editor greys it out with this; the insert endpoint refuses it; the settings form
     * won't tick it.
     *
     * @param array<string, string> $presetLabels
     */
    public static function patternReason(FieldSettings $settings, Pattern $pattern, ?PartSet $set = null, array $presetLabels = []): ?string
    {
        $found = self::inPattern($settings, $pattern);
        if ($found === []) {
            return null;
        }
        $components = [];
        $layouts = false;
        foreach ($found as $f) {
            if ($f['kind'] === 'component') {
                $components[$f['name']] = $set?->component($f['name'])?->label ?? $f['name'];
            } else {
                $layouts = true;
            }
        }
        $bits = [];
        if ($components !== []) {
            $bits[] = self::list(array_values($components));
        }
        if ($layouts) {
            $bits[] = $settings->singleColumn() ? 'a multi-column or nested layout' : 'a layout';
        }

        return sprintf('It holds %s, which this field doesn\'t allow.', implode(' and ', $bits));
    }

    /**
     * The layout preset a blank section of this shell starts with, as the Insert endpoint makes it:
     * the shell's own starting layouts when it has them (null here), else "full" when the shell and
     * the field allow it, else the first preset both allow. False when there's none.
     *
     * @param list<array{name: string, spans: list<int>}> $presets the grid's
     */
    public static function sectionPreset(FieldSettings $settings, Section $shell, array $presets): string|false|null
    {
        if ($shell->tree !== null && $shell->tree !== []) {
            return null;
        }
        $columns = [];
        foreach ($presets as $p) {
            $columns[(string) $p['name']] = count((array) $p['spans']);
        }
        $names = $shell->presets ?? array_keys($columns);
        if ($names === [] && $columns === []) {
            // No grid (no live build): the shell's, else "full", as before B7.
            return $settings->allowsLayout('full', 1, 1) ? 'full' : false;
        }
        $ok = fn (string $n) => $settings->allowsLayout($n, 1, $columns[$n] ?? 1) && ($columns === [] || isset($columns[$n]));
        if (in_array('full', $names, true) && $ok('full')) {
            return 'full';
        }
        foreach ($names as $n) {
            if ($ok($n)) {
                return $n;
            }
        }

        return false;
    }

    /**
     * Why editors can't make a section of this shell in this field (its starting layouts aren't
     * allowed, or no preset it takes is), or null. For the default section and the Insert endpoint.
     *
     * @param list<array{name: string, spans: list<int>}> $presets
     * @param array<string, string> $presetLabels
     */
    public static function shellReason(FieldSettings $settings, Section $shell, array $presets, array $presetLabels = []): ?string
    {
        if (! $settings->restricts()) {
            return null;
        }
        if ($shell->tree !== null && $shell->tree !== []) {
            $page = ['sections' => [['section' => $shell->name, 'layouts' => $shell->tree]]];
            $found = self::inPage($settings, $page);

            return $found === [] ? null : sprintf('The %s shell starts with %s, which this field doesn\'t allow.', $shell->label, self::found($found, $presetLabels));
        }
        if (self::sectionPreset($settings, $shell, $presets) === false) {
            return $settings->singleColumn()
                ? sprintf('The %s shell takes no one-column layout, and this field\'s content stacks in one column.', $shell->label)
                : sprintf('The %s shell takes none of the layouts this field allows.', $shell->label);
        }

        return null;
    }

    /** @param list<array{kind: string, name: string}> $found @param array<string, string> $presetLabels */
    private static function found(array $found, array $presetLabels): string
    {
        $names = [];
        foreach ($found as $f) {
            $names[] = $f['kind'] === 'component' ? 'the ' . $f['name'] . ' component' : 'a ' . ($presetLabels[$f['name']] ?? $f['name']) . ' layout';
        }

        return self::list(array_values(array_unique($names)));
    }

    /** "a", "a and b", "a, b and c". @param list<string> $items */
    public static function list(array $items): string
    {
        if (count($items) < 2) {
            return (string) ($items[0] ?? '');
        }

        return implode(', ', array_slice($items, 0, -1)) . ' and ' . $items[count($items) - 1];
    }
}
