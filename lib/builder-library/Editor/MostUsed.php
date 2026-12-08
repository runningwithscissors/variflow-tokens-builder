<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Editor;

use BisonDigital\VariflowBuilder\Library\Page\FieldSettings;
use BisonDigital\VariflowBuilder\Library\Page\Limits;
use BisonDigital\VariflowBuilder\Library\Page\PageTree;
use BisonDigital\VariflowBuilder\Library\Page\Restrictions;
use BisonDigital\VariflowBuilder\Library\Parts\PartSet;

/**
 * The start prompt's section patterns: the field's allowed section patterns, most used first
 * (copies across the channel's pages), then in the order the site lists them. B7: not one that
 * holds a component or layout the field doesn't allow (the start prompt couldn't insert it); B9:
 * nor one holding more of a part, or more sections, than the field allows on a page.
 */
final class MostUsed
{
    /**
     * @param iterable<string> $stored the field's stored values across the channel
     * @return list<array{name: string, count: int}>
     */
    public static function patterns(PartSet $set, FieldSettings $settings, iterable $stored, int $limit = 6): array
    {
        $order = [];
        foreach ($set->patterns() as $i => $p) {
            if ($p->root === 'section' && $settings->allowsPattern($p->name) && Restrictions::patternReason($settings, $p) === null && Limits::patternReason($settings, $p) === null) {
                $order[$p->name] = $i;
            }
        }
        $counts = array_fill_keys(array_keys($order), 0);
        foreach ($stored as $value) {
            try {
                $tree = PageTree::decode((string) $value);
            } catch (\InvalidArgumentException) {
                continue;
            }
            foreach (PageTree::sections($tree) as $section) {
                $name = $section['pattern'] ?? null;
                if (is_string($name) && isset($counts[$name])) {
                    $counts[$name]++;
                }
            }
        }
        $names = array_keys($counts);
        usort($names, fn ($a, $b) => [$counts[$b], $order[$a]] <=> [$counts[$a], $order[$b]]);
        $out = [];
        foreach (array_slice($names, 0, $limit) as $name) {
            $out[] = ['name' => $name, 'count' => $counts[$name]];
        }

        return $out;
    }
}
