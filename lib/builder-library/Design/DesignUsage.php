<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Design;

/**
 * D2: the pages whose stored trees use any of a set of references (DesignRefs). A page tree stores
 * references as plain string values (a node's "look", "variant" and "appearance"), so every string
 * in the tree is compared, exactly.
 */
final class DesignUsage
{
    /**
     * @param iterable<array{entry_id: int, title: string, data: string}> $rows page trees (DbTreeStore::rows())
     * @param array<string, string>                                         $refs reference => kind
     * @return list<array{entry_id: int, title: string, refs: list<string>}>
     */
    public static function pages(iterable $rows, array $refs): array
    {
        if ($refs === []) {
            return [];
        }
        $out = [];
        foreach ($rows as $row) {
            $tree = json_decode((string) $row['data'], true);
            if (! is_array($tree)) {
                continue;
            }
            $found = [];
            array_walk_recursive($tree, function ($v) use ($refs, &$found): void {
                if (is_string($v) && isset($refs[$v])) {
                    $found[$v] = true;
                }
            });
            if ($found === []) {
                continue;
            }
            $id = (int) $row['entry_id'];
            $names = array_keys($found);
            if (isset($out[$id])) {
                $out[$id]['refs'] = array_values(array_unique([...$out[$id]['refs'], ...$names]));
            } else {
                $out[$id] = ['entry_id' => $id, 'title' => (string) $row['title'], 'refs' => $names];
            }
        }
        foreach ($out as &$page) {
            sort($page['refs']);
        }

        return array_values($out);
    }
}
