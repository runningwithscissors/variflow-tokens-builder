<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Edit;

use BisonDigital\VariflowBuilder\Library\Page\PageTree;
use BisonDigital\VariflowBuilder\Library\Parts\Part;

/** Which pages use a section or component, from the Builder fields' stored trees. */
final class PartUsage
{
    /**
     * @param iterable<array{entry_id: int, title: string, data: string}> $rows stored Builder values
     * @return list<array{entry_id: int, title: string, count: int}> pages using it, with how many times
     */
    public static function pages(iterable $rows, string $kind, string $name): array
    {
        $out = [];
        foreach ($rows as $row) {
            $tree = json_decode((string) $row['data'], true);
            if (! is_array($tree)) {
                continue;
            }
            $count = 0;
            foreach (PageTree::walk($tree) as $n) {
                if ($kind === Part::SECTION && $n['kind'] === 'section' && ($n['node']['section'] ?? null) === $name) {
                    $count++;
                } elseif ($kind === Part::COMPONENT && $n['kind'] === 'component' && ($n['node']['type'] ?? null) === $name) {
                    $count++;
                }
            }
            if ($count > 0) {
                $id = (int) $row['entry_id'];
                if (isset($out[$id])) {
                    $out[$id]['count'] += $count;
                } else {
                    $out[$id] = ['entry_id' => $id, 'title' => (string) $row['title'], 'count' => $count];
                }
            }
        }

        return array_values($out);
    }
}
