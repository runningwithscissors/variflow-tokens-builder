<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Content;

use BisonDigital\VariflowBuilder\Library\Page\NodeNames;
use BisonDigital\VariflowBuilder\Library\Page\PageTree;
use BisonDigital\VariflowBuilder\Library\Parts\Component;
use BisonDigital\VariflowBuilder\Library\Parts\PartSet;
use BisonDigital\VariflowBuilder\Library\Parts\Picks;

/**
 * B5.5: which pages pick an entry (variflow:builder:usage --entry). Read from the stored trees
 * (the content source's rows, TreeStore::rows() pre-filtered on the ID), as Builder › Patterns
 * finds a pattern's copies: Builder keeps no index of its own, and Tokens' usage index records
 * token references (an entry ID there would trip its build guard and remaps). Always current;
 * one query per Builder field.
 */
final class EntryUsage
{
    public function __construct(private readonly TreeStore $store, private readonly ?PartSet $set = null)
    {
    }

    /**
     * Every pick of $entryId on the site's pages: the page (entry and Builder field), the node and
     * its field, and where it is ("Home › Section 3 › … › Featured stories").
     *
     * @return list<array{entry_id: int, field_id: int, title: string, node: string, field: string, position: int, where: string}>
     */
    public function of(int $siteId, int $entryId): array
    {
        if ($entryId < 1) {
            return [];
        }
        $out = [];
        $names = new NodeNames($this->set);
        foreach ($this->store->rows($siteId, null, (string) $entryId) as $row) {
            try {
                $tree = PageTree::decode($row['data']);
            } catch (\InvalidArgumentException) {
                continue;
            }
            array_push($out, ...self::picksIn($tree, $entryId, $this->set, $names, $row));
        }

        return $out;
    }

    /**
     * @param array{entry_id: int, field_id: int, title: string} $row
     * @return list<array{entry_id: int, field_id: int, title: string, node: string, field: string, position: int, where: string}>
     */
    public static function picksIn(array $tree, int $entryId, ?PartSet $set, NodeNames $names, array $row): array
    {
        $out = [];
        foreach (PageTree::walk($tree) as $e) {
            $node = $e['node'];
            if ($e['kind'] === 'layout' || ! is_array($node['fields'] ?? null)) {
                continue;
            }
            $part = is_string($node['type'] ?? null) ? $set?->component($node['type']) : null;
            foreach ($node['fields'] as $name => $value) {
                // With the parts: only entries fields. Without (a site whose part is gone): any list holding the ID.
                $field = $part instanceof Component ? $part->field((string) $name) : null;
                if (($part !== null && $field?->type !== 'entries') || ! is_array($value)) {
                    continue;
                }
                $position = array_search($entryId, Picks::ids($value), true);
                if ($position === false) {
                    continue;
                }
                $out[] = [
                    'entry_id' => $row['entry_id'],
                    'field_id' => $row['field_id'],
                    'title' => $row['title'],
                    'node' => (string) ($node['id'] ?? ''),
                    'field' => (string) $name,
                    'position' => $position + 1,
                    'where' => $row['title'] . ' › ' . $names->describe($tree, $e['pointer']),
                ];
            }
        }

        return $out;
    }
}
