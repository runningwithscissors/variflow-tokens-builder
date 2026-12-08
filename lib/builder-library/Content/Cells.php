<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Content;

use BisonDigital\VariflowBuilder\Library\Page\NodeNames;
use BisonDigital\VariflowBuilder\Library\Page\PageTree;
use BisonDigital\VariflowBuilder\Library\Parts\PartSet;

/**
 * The token references in a page: every node's look ("scheme:dark"), variant ("button:outline")
 * and token appearance values ("space.xl"), and (M3) motion presets ("motion:rise", a layout's
 * entrance too); container widths, "none" and stagger aren't references. Each is a place with
 * a stable key, "<field id>:<node id>:<key>" ("12:s1:look", "12:c4:appearance.space_above"),
 * and a readable name ("Home › Hero › look").
 */
final class Cells
{
    /**
     * @return list<array{item: string, node: string, key: string, value: string, description: string}>
     */
    public static function of(array $tree, int $fieldId, string $title = '', ?PartSet $set = null): array
    {
        $names = new NodeNames($set);
        $labels = [];
        $out = [];
        foreach (PageTree::walk($tree) as $e) {
            $node = $e['node'];
            $id = $node['id'] ?? null;
            $label = $e['kind'] === 'section' ? $names->sectionLabel($node, false) : $names->itemLabel($node);
            $labels[$e['pointer']] = $e['kind'] === 'layout' ? null : $label;
            // M3: a layout has references only when it has an entrance (motion:rise).
            if (! is_string($id) || $id === '' || ($e['kind'] === 'layout' && self::refs($node) === [])) {
                continue;
            }
            if ($e['kind'] === 'layout') {
                $label = 'layout ' . (string) ($node['preset'] ?? '');
            }
            $trail = [];
            for ($p = $e['pointer']; $p !== null && $p !== ''; $p = self::parent($p)) {
                if (($labels[$p] ?? null) !== null) {
                    array_unshift($trail, $labels[$p]);
                }
            }
            if ($e['kind'] === 'layout') {
                $trail[] = $label;
            }
            $prefix = implode(' › ', array_filter([$title, ...$trail], fn ($s) => $s !== ''));
            foreach (self::refs($node) as $key => $value) {
                $out[] = [
                    'item' => $fieldId . ':' . $id . ':' . $key,
                    'node' => $id,
                    'key' => $key,
                    'value' => $value,
                    'description' => $prefix . ' › ' . (str_starts_with($key, 'appearance.') ? substr($key, 11) : $key),
                ];
            }
        }

        return $out;
    }

    /** A node's token references by key: look, variant, appearance.<name>. @return array<string, string> */
    public static function refs(array $node): array
    {
        $out = [];
        foreach (['look', 'variant'] as $key) {
            if (is_string($node[$key] ?? null)) {
                $out[$key] = $node[$key];
            }
        }
        foreach ((array) ($node['appearance'] ?? []) as $name => $v) {
            // Not container widths, and not M3's "none" (no entrance or hover preset) or stagger's
            // true and false: they aren't references.
            if (is_string($v) && $name !== 'container' && ! ($v === 'none' && in_array($name, ['entrance', 'interaction'], true))) {
                $out['appearance.' . $name] = $v;
            }
        }

        return $out;
    }

    /** $tree with the reference at $key on node $id set to $to (null or "" removes it: the default). */
    public static function set(array $tree, string $id, string $key, ?string $to): ?array
    {
        $found = PageTree::find($tree, $id);
        if ($found === null) {
            return null;
        }
        $node = $found['node'];
        $to = $to === null || trim($to) === '' ? null : trim($to);
        if (str_starts_with($key, 'appearance.')) {
            $name = substr($key, 11);
            $appearance = is_array($node['appearance'] ?? null) ? $node['appearance'] : [];
            if ($to === null) {
                unset($appearance[$name]);
            } else {
                $appearance[$name] = $to;
            }
            if ($appearance === []) {
                unset($node['appearance']);
            } else {
                $node['appearance'] = $appearance;
            }
        } elseif (in_array($key, ['look', 'variant'], true)) {
            if ($to === null) {
                unset($node[$key]);
            } else {
                $node[$key] = $to;
            }
        } else {
            return null;
        }

        return PageTree::put($tree, $found['pointer'], $node);
    }

    private static function parent(string $p): ?string
    {
        // Up one node: drop "/children/n", "/columns/c/k", "/layouts/j".
        foreach (['#/children/\d+$#', '#/columns/\d+/\d+$#', '#/layouts/\d+$#'] as $re) {
            if (preg_match($re, $p) === 1) {
                return (string) preg_replace($re, '', $p);
            }
        }

        return null;
    }
}
