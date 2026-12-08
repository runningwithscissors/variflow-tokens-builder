<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Page;

/**
 * Node ids: Builder gives every section, layout and component an id, unique within the page,
 * that never changes while the node exists (usage rows, the live canvas and pattern syncing key
 * on it). New ids are a letter for the kind (s, l, c) and the next number on the page: "s1",
 * "l2", "c3". Existing ids are kept, whatever they look like, as long as they're valid.
 */
final class Ids
{
    public const PATTERN = '/^[a-z][a-z0-9_-]{0,31}$/';

    private const PREFIX = ['section' => 's', 'layout' => 'l', 'component' => 'c'];

    /** $tree with an id on every node that has none (or an invalid or repeated one). */
    public static function assign(array $tree): array
    {
        $seen = [];
        $next = 1;
        foreach (PageTree::walk($tree) as $e) {
            $id = $e['node']['id'] ?? null;
            if (is_string($id) && preg_match('/^[slc](\d+)$/', $id, $m) === 1) {
                $next = max($next, (int) $m[1] + 1);
            }
        }
        // Walk again, writing: pointers stay valid because only "id" keys change.
        foreach (iterator_to_array(PageTree::walk($tree), false) as $e) {
            $id = $e['node']['id'] ?? null;
            if (is_string($id) && preg_match(self::PATTERN, $id) === 1 && ! isset($seen[$id])) {
                $seen[$id] = true;
                continue;
            }
            $id = self::PREFIX[$e['kind']] . $next++;
            $seen[$id] = true;
            $node = PageTree::at($tree, $e['pointer']);
            $tree = PageTree::put($tree, $e['pointer'], ['id' => $id] + array_diff_key((array) $node, ['id' => true]));
        }

        return $tree;
    }

    /** Ids that appear more than once, or aren't valid: pointer => message. @return array<string, string> */
    public static function problems(array $tree): array
    {
        $out = [];
        $seen = [];
        foreach (PageTree::walk($tree) as $e) {
            $id = $e['node']['id'] ?? null;
            if ($id === null) {
                $out[$e['pointer']] = 'has no id (Builder gives every node one when it saves).';
            } elseif (! is_string($id) || preg_match(self::PATTERN, $id) !== 1) {
                $out[$e['pointer'] . '/id'] = 'id is lowercase letters, digits, "-" and "_", starting with a letter, up to 32 characters.';
            } elseif (isset($seen[$id])) {
                $out[$e['pointer'] . '/id'] = sprintf('id "%s" is also used at %s; ids are unique within a page.', $id, $seen[$id]);
            } else {
                $seen[$id] = $e['pointer'];
            }
        }

        return $out;
    }
}
