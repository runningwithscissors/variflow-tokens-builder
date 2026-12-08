<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Content;

use BisonDigital\VariflowBuilder\Library\Page\FieldSettings;
use BisonDigital\VariflowBuilder\Library\Page\NodeNames;
use BisonDigital\VariflowBuilder\Library\Page\PageTree;
use BisonDigital\VariflowBuilder\Library\Page\Restrictions;
use BisonDigital\VariflowBuilder\Library\Parts\PartSet;

/**
 * B7: pages that hold a component or layout their field no longer allows (Restrictions), for
 * variflow:builder:verify's notes and variflow:builder:usage --not-allowed. Read from the stored
 * trees, one query per Builder field, like EntryUsage. Fields that allow everything are skipped.
 */
final class NotAllowed
{
    public function __construct(private readonly TreeStore $store, private readonly ?PartSet $set = null)
    {
    }

    /**
     * @param array<int, array{name: string, settings: FieldSettings}> $fields Builder fields by ID
     * @return list<array{entry_id: int, field_id: int, field: string, title: string, kind: string, name: string, label: string, where: string}>
     */
    public function find(int $siteId, array $fields): array
    {
        $restricted = array_filter($fields, fn (array $f) => $f['settings']->restricts());
        if ($restricted === []) {
            return [];
        }
        $names = new NodeNames($this->set);
        $out = [];
        foreach ($this->store->rows($siteId) as $row) {
            $field = $restricted[$row['field_id']] ?? null;
            if ($field === null) {
                continue;
            }
            try {
                $tree = PageTree::decode($row['data']);
            } catch (\InvalidArgumentException) {
                continue;
            }
            foreach (Restrictions::inPage($field['settings'], $tree) as $found) {
                $out[] = [
                    'entry_id' => $row['entry_id'],
                    'field_id' => $row['field_id'],
                    'field' => $field['name'],
                    'title' => $row['title'],
                    'kind' => $found['kind'],
                    'name' => $found['name'],
                    'label' => $found['kind'] === 'component' ? ($this->set?->component($found['name'])?->label ?? $found['name']) : $found['name'] . ' layout',
                    'where' => $row['title'] . ' › ' . $names->describe($tree, $found['pointer']),
                ];
            }
        }

        return $out;
    }

    /**
     * One line per field for verify: "Field fh_builder: 2 pages hold parts it doesn't allow (About:
     * Video; Home: 8/4 layout)."
     *
     * @param list<array{entry_id: int, field: string, title: string, label: string}> $found
     * @return list<string>
     */
    public static function notes(array $found): array
    {
        $by = [];
        foreach ($found as $f) {
            $by[$f['field']][$f['entry_id']]['title'] = $f['title'];
            $by[$f['field']][$f['entry_id']]['parts'][$f['label']] = true;
        }
        $out = [];
        foreach ($by as $field => $pages) {
            $list = [];
            foreach (array_slice($pages, 0, 5, true) as $page) {
                $list[] = $page['title'] . ': ' . implode(', ', array_keys($page['parts']));
            }
            $n = count($pages);
            $out[] = sprintf('Field %s: %d page%s hold%s parts the field doesn\'t allow (%s%s). They render as before; editors see them marked, with Remove. variflow:builder:usage --not-allowed lists them.', $field, $n, $n === 1 ? '' : 's', $n === 1 ? 's' : '', implode('; ', $list), $n > 5 ? sprintf('; and %d more', $n - 5) : '');
        }

        return $out;
    }
}
