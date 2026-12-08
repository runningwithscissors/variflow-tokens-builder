<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Patterns;

use BisonDigital\VariflowBuilder\Library\Page\PageTree;
use BisonDigital\VariflowBuilder\Library\Parts\PartSet;

/**
 * A saved pattern's tree as a page, for "Edit tree" (B5: Builder › Patterns opens the full-screen
 * editor on it), and back. A section pattern's tree is a page's sections. A content pattern's items
 * go in one column: a `full` layout in a holder section (the site's first open shell that allows
 * `full`), which saving takes away again.
 */
final class PatternPage
{
    /** @param list<mixed> $tree @return array<string, mixed> */
    public static function page(string $root, array $tree, PartSet $set): array
    {
        if ($root === 'section') {
            return ['v' => PageTree::VERSION, 'sections' => array_values($tree)];
        }
        $holder = self::holder($set);
        if ($holder === null) {
            throw new \InvalidArgumentException('Editing a content pattern needs a section shell whose content is open and that allows the full layout.');
        }

        return ['v' => PageTree::VERSION, 'sections' => [['section' => $holder, 'layouts' => [['preset' => 'full', 'columns' => [array_values($tree)]]]]]];
    }

    /** The shell content patterns are edited in. */
    public static function holder(PartSet $set): ?string
    {
        foreach ($set->sections() as $s) {
            if ($s->content !== 'fixed' && ($s->presets === null || in_array('full', $s->presets, true))) {
                return $s->name;
            }
        }

        return null;
    }

    /**
     * The pattern's tree from the edited page, ids and copy bookkeeping stripped.
     *
     * @param array<string, mixed> $page
     * @return list<mixed>
     * @throws \InvalidArgumentException when a content pattern's page isn't one column any more
     */
    public static function tree(string $root, array $page): array
    {
        $sections = PageTree::sections($page);
        if ($root === 'section') {
            if ($sections === []) {
                throw new \InvalidArgumentException('A section pattern needs at least one section.');
            }

            return array_map(fn ($s) => Copies::clean($s), $sections);
        }
        $layouts = $sections[0]['layouts'] ?? null;
        if (count($sections) !== 1 || ! is_array($layouts) || count($layouts) !== 1 || ($layouts[0]['preset'] ?? null) !== 'full' || count((array) ($layouts[0]['columns'] ?? [])) !== 1) {
            throw new \InvalidArgumentException('A content pattern is what one column holds: keep everything in the one column of the one section.');
        }
        $items = array_values((array) $layouts[0]['columns'][0]);
        if ($items === []) {
            throw new \InvalidArgumentException('A pattern\'s tree can\'t be empty.');
        }

        return array_map(fn ($i) => Copies::clean($i), $items);
    }
}
