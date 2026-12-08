<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Page;

/**
 * A Builder page: the tree one Builder field stores, as JSON in the field's data column. v1:
 *
 *   {"v": 1, "sections": [section…]}
 *
 *   section    {"id", "section": <shell>, "pattern"?, "patternVersion"?, "lock"?, "look"?, "variant"?,
 *               "appearance"?, "fields"?, "layouts": [layout…]}
 *   layout     {"id", "preset": "8/4", "columns": [[item…], …], "order"?: "reverse"}
 *   component  {"id", "type": <component>, "fields"?, "look"?, "variant"?, "appearance"?,
 *               "children"?: [component…], "query"?: {control: value}, "pattern"?, "patternVersion"?}
 *
 * An item in a column is a component or a layout (told apart by "type" / "preset"). Ids are
 * Builder's (Ids::assign), unique within the page. No HTML is ever stored: only part names, token
 * references, field values and query control values.
 */
final class PageTree
{
    public const VERSION = 1;

    /** @return array{v: int, sections: list<mixed>} */
    public static function blank(): array
    {
        return ['v' => self::VERSION, 'sections' => []];
    }

    /**
     * The stored value as a tree: '' (or whitespace) is a page with no sections. Upgrades older
     * versions (Upgrader). Throws \InvalidArgumentException for something that isn't a tree.
     *
     * @return array<string, mixed>
     */
    public static function decode(string $stored, ?Upgrader $upgrader = null): array
    {
        if (trim($stored) === '') {
            return self::blank();
        }
        try {
            $tree = json_decode($stored, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new \InvalidArgumentException('The page isn\'t valid JSON: ' . $e->getMessage() . '.');
        }
        if (! is_array($tree) || ($tree !== [] && array_is_list($tree))) {
            throw new \InvalidArgumentException('A page is an object: {"v": 1, "sections": [ … ]}.');
        }

        return ($upgrader ?? new Upgrader())->upgrade($tree);
    }

    /** What the field stores: '' for a page with no sections (so {if my_field} is false), else JSON. */
    public static function encode(array $tree): string
    {
        $sections = $tree['sections'] ?? [];
        if (! is_array($sections) || $sections === []) {
            return '';
        }

        return json_encode(['v' => $tree['v'] ?? self::VERSION] + $tree, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /** @return list<array<string, mixed>> the sections that are objects */
    public static function sections(array $tree): array
    {
        $out = [];
        foreach ((array) ($tree['sections'] ?? []) as $s) {
            if (is_array($s) && ! array_is_list($s)) {
                $out[] = $s;
            }
        }

        return $out;
    }

    public static function isLayout(mixed $node): bool
    {
        return is_array($node) && array_key_exists('preset', $node) && ! array_key_exists('type', $node);
    }

    public static function isComponent(mixed $node): bool
    {
        return is_array($node) && array_key_exists('type', $node);
    }

    /**
     * Every node, depth first, with its JSON pointer and kind (section, layout, component), its
     * parent's pointer and its section's index. Skips anything that isn't an object.
     *
     * @return \Generator<int, array{kind: string, node: array<string, mixed>, pointer: string, parent: ?string, section: int}>
     */
    public static function walk(array $tree): \Generator
    {
        foreach ((array) ($tree['sections'] ?? []) as $i => $section) {
            if (! is_array($section) || ($section !== [] && array_is_list($section))) {
                continue;
            }
            $p = "/sections/{$i}";
            yield ['kind' => 'section', 'node' => $section, 'pointer' => $p, 'parent' => null, 'section' => (int) $i];
            foreach ((array) ($section['layouts'] ?? []) as $j => $layout) {
                yield from self::walkItem($layout, "{$p}/layouts/{$j}", $p, (int) $i);
            }
        }
    }

    private static function walkItem(mixed $node, string $p, string $parent, int $section): \Generator
    {
        if (! is_array($node) || ($node !== [] && array_is_list($node))) {
            return;
        }
        if (self::isLayout($node)) {
            yield ['kind' => 'layout', 'node' => $node, 'pointer' => $p, 'parent' => $parent, 'section' => $section];
            foreach ((array) ($node['columns'] ?? []) as $c => $items) {
                foreach ((array) $items as $k => $item) {
                    yield from self::walkItem($item, "{$p}/columns/{$c}/{$k}", $p, $section);
                }
            }

            return;
        }
        if (! self::isComponent($node)) {
            return;
        }
        yield ['kind' => 'component', 'node' => $node, 'pointer' => $p, 'parent' => $parent, 'section' => $section];
        foreach ((array) ($node['children'] ?? []) as $n => $child) {
            yield from self::walkItem($child, "{$p}/children/{$n}", $p, $section);
        }
    }

    /** The node at a JSON pointer, or null. */
    public static function at(array $tree, string $pointer): mixed
    {
        $node = $tree;
        foreach (array_slice(explode('/', $pointer), 1) as $segment) {
            if (! is_array($node) || ! array_key_exists($segment, $node)) {
                return null;
            }
            $node = $node[$segment];
        }

        return $node;
    }

    /** The node whose id is $id, with its pointer, or null. @return array{kind: string, node: array<string, mixed>, pointer: string, parent: ?string, section: int}|null */
    public static function find(array $tree, string $id): ?array
    {
        foreach (self::walk($tree) as $entry) {
            if (($entry['node']['id'] ?? null) === $id) {
                return $entry;
            }
        }

        return null;
    }

    /** $tree with the node at $pointer replaced by $node. */
    public static function put(array $tree, string $pointer, array $node): array
    {
        $segments = array_slice(explode('/', $pointer), 1);
        $ref = &$tree;
        foreach ($segments as $segment) {
            if (! is_array($ref) || ! array_key_exists($segment, $ref)) {
                throw new \InvalidArgumentException("No node at {$pointer}.");
            }
            $ref = &$ref[$segment];
        }
        $ref = $node;
        unset($ref);

        return $tree;
    }
}
