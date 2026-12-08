<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Patterns;

use BisonDigital\VariflowBuilder\Library\Page\PageTree;
use BisonDigital\VariflowBuilder\Library\Parts\Pattern;

/**
 * Pattern copies on a page (B5). A copy stores where it came from, for lock rules now and for
 * 1.1's sync:
 *
 *   {"pattern": "newsletter", "patternVersion": 2, "patternSource": "db", "lock": "locked", …}
 *
 * ("lock" on a section copy only, as before.) Detaching keeps that as history and drops the rest,
 * so the copy is open, sync skips it and reports can still say where it came from:
 *
 *   {"detachedFrom": {"pattern": "newsletter", "version": 2, "source": "db"}, …}
 */
final class Copies
{
    public const SOURCE = 'patternSource';
    public const DETACHED = 'detachedFrom';
    /** What a page adds to a node that came from a pattern. */
    public const KEYS = ['pattern', 'patternVersion', self::SOURCE, 'lock', self::DETACHED];

    /** A detached copy: open, with where it came from. @param array<string, mixed> $node @return array<string, mixed> */
    public static function detach(array $node): array
    {
        if (! is_string($node['pattern'] ?? null)) {
            return $node;
        }
        $from = ['pattern' => $node['pattern']];
        if (is_int($node['patternVersion'] ?? null)) {
            $from['version'] = $node['patternVersion'];
        }
        if (is_string($node[self::SOURCE] ?? null)) {
            $from['source'] = $node[self::SOURCE];
        }
        unset($node['pattern'], $node['patternVersion'], $node[self::SOURCE], $node['lock']);
        $node[self::DETACHED] = $from;

        return $node;
    }

    /** A node without ids and without any copy bookkeeping, at every depth (what a pattern stores). */
    public static function clean(mixed $node): mixed
    {
        if (! is_array($node)) {
            return $node;
        }
        $out = [];
        foreach ($node as $k => $v) {
            if ($k === 'id' || (is_string($k) && in_array($k, self::KEYS, true))) {
                continue;
            }
            $out[$k] = self::clean($v);
        }

        return $out;
    }

    /**
     * Nodes made copies of a pattern where they stand (Save as pattern's "replace the selection"):
     * ids kept, bookkeeping as an insert of the pattern would add it.
     *
     * @param list<array<string, mixed>> $nodes
     * @return list<array<string, mixed>>
     */
    public static function link(array $nodes, Pattern $pattern): array
    {
        $out = [];
        foreach ($nodes as $node) {
            $id = $node['id'] ?? null;
            $node = self::keepIds($node);
            if ($pattern->root === 'section') {
                $node = ['section' => $node['section'] ?? null, 'pattern' => $pattern->name, 'patternVersion' => $pattern->version, self::SOURCE => $pattern->source, 'lock' => $pattern->lock] + $node;
            } elseif (PageTree::isComponent($node)) {
                $node = ['type' => $node['type']] + $node + ['pattern' => $pattern->name, 'patternVersion' => $pattern->version, self::SOURCE => $pattern->source];
            }
            if ($id !== null) {
                $node = ['id' => $id] + $node;
            }
            $out[] = $node;
        }

        return $out;
    }

    /** Bookkeeping out, ids kept. */
    private static function keepIds(mixed $node): mixed
    {
        if (! is_array($node)) {
            return $node;
        }
        $out = [];
        foreach ($node as $k => $v) {
            if (is_string($k) && in_array($k, self::KEYS, true)) {
                continue;
            }
            $out[$k] = self::keepIds($v);
        }

        return $out;
    }

    /**
     * Copies per pattern across stored pages: name => {copies, pages, outdated}. A content
     * pattern's copy is its first component (each item of the copy carries the name; consecutive
     * ones with the same name count once). Detached copies don't count.
     *
     * @param iterable<string>        $values stored field values (a page's tree as JSON)
     * @param array<string, int>      $versions pattern name => current version, for "outdated"
     * @return array<string, array{copies: int, pages: int, outdated: int}>
     */
    public static function usage(iterable $values, array $versions = []): array
    {
        $out = [];
        foreach ($values as $value) {
            try {
                $tree = PageTree::decode((string) $value);
            } catch (\InvalidArgumentException) {
                continue;
            }
            $seen = [];
            $runs = [];
            foreach (PageTree::walk($tree) as $e) {
                $name = $e['node']['pattern'] ?? null;
                if (! is_string($name) || $e['kind'] === 'layout') {
                    continue;
                }
                // A content pattern's items side by side in one list are one copy.
                $cut = (int) strrpos($e['pointer'], '/');
                $run = $name . '|' . substr($e['pointer'], 0, $cut);
                $index = (int) substr($e['pointer'], $cut + 1);
                $continues = $e['kind'] !== 'section' && ($runs[$run] ?? null) === $index - 1;
                $runs[$run] = $index;
                if ($continues) {
                    continue;
                }
                $out[$name] ??= ['copies' => 0, 'pages' => 0, 'outdated' => 0];
                $out[$name]['copies']++;
                if (isset($versions[$name]) && is_int($e['node']['patternVersion'] ?? null) && $e['node']['patternVersion'] < $versions[$name]) {
                    $out[$name]['outdated']++;
                }
                $seen[$name] = true;
            }
            foreach (array_keys($seen) as $name) {
                $out[$name]['pages']++;
            }
        }
        ksort($out);

        return $out;
    }
}
