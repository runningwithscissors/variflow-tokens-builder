<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Content;

use BisonDigital\VariflowBuilder\Library\Page\FieldSettings;
use BisonDigital\VariflowBuilder\Library\Page\Limits;
use BisonDigital\VariflowBuilder\Library\Page\NodeNames;
use BisonDigital\VariflowBuilder\Library\Page\PageTree;
use BisonDigital\VariflowBuilder\Library\Parts\PartSet;

/**
 * B9: pages over their field's per-page limits (Limits), for variflow:builder:verify's notes and
 * variflow:builder:usage --over-limit. Read from the stored trees, like NotAllowed. Fields without
 * limits are skipped.
 */
final class OverLimit
{
    public function __construct(private readonly TreeStore $store, private readonly ?PartSet $set = null)
    {
    }

    /**
     * Each extra on each page: {entry_id, field_id, field, title, code, kind, name, label, max, where}.
     *
     * @param array<int, array{name: string, settings: FieldSettings}> $fields Builder fields by ID
     * @return list<array{entry_id: int, field_id: int, field: string, title: string, code: string, kind: string, name: string, label: string, max: int, where: string}>
     */
    public function find(int $siteId, array $fields): array
    {
        $limited = array_filter($fields, fn (array $f) => $f['settings']->limitsAnything());
        if ($limited === []) {
            return [];
        }
        $names = new NodeNames($this->set);
        $out = [];
        foreach ($this->store->rows($siteId) as $row) {
            $field = $limited[$row['field_id']] ?? null;
            if ($field === null) {
                continue;
            }
            try {
                $tree = PageTree::decode($row['data']);
            } catch (\InvalidArgumentException) {
                continue;
            }
            foreach (Limits::inPage($field['settings'], $tree) as $found) {
                $sections = $found['code'] === Limits::SECTIONS;
                $part = $found['kind'] === 'section' ? $this->set?->section($found['name']) : $this->set?->component($found['name']);
                $out[] = [
                    'entry_id' => $row['entry_id'],
                    'field_id' => $row['field_id'],
                    'field' => $field['name'],
                    'title' => $row['title'],
                    'code' => $found['code'],
                    'kind' => $found['kind'],
                    'name' => $found['name'],
                    'label' => $sections ? sprintf('more than %d section%s', $found['max'], $found['max'] === 1 ? '' : 's') : sprintf('%s (at most %d)', $part?->label ?? $found['name'], $found['max']),
                    'max' => $found['max'],
                    'where' => $row['title'] . ' › ' . $names->describe($tree, $found['pointer']),
                ];
            }
        }

        return $out;
    }

    /**
     * One line per field for verify: "Field fh_builder: 2 pages are over its per-page limits (About:
     * Hero (at most 1); Home: more than 3 sections)."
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
            $out[] = sprintf('Field %s: %d page%s %s over its per-page limits (%s%s). They render as before; editors see the extras marked "Over this field\'s limit", with Remove. variflow:builder:usage --over-limit lists them.', $field, $n, $n === 1 ? '' : 's', $n === 1 ? 'is' : 'are', implode('; ', $list), $n > 5 ? sprintf('; and %d more', $n - 5) : '');
        }

        return $out;
    }
}
