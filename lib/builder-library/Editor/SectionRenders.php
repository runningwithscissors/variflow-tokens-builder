<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Editor;

use BisonDigital\VariflowBuilder\Library\Page\PageValidator;
use BisonDigital\VariflowBuilder\Library\Page\PageTree;

/**
 * The editor's render endpoint (B3): sections of the editor's unsaved tree, rendered as the page
 * renders them in preview, for the live canvas to swap in place.
 *
 * The lock rules apply as on a save: a section that breaks them (a restyled locked copy, a fixed
 * shell rearranged) isn't rendered; the answer says why, and the canvas keeps what it shows.
 * Other problems render as the page does (Builder's in-page notice where a node is skipped).
 */
final class SectionRenders
{
    /**
     * @param \Closure(array<string, mixed>, list<string>): array<string, ?string> $render the sections by id (null: no such section)
     */
    public function __construct(private readonly PageValidator $validator, private readonly \Closure $render)
    {
    }

    /**
     * @param array<string, mixed>      $tree     the editor's tree, ids assigned
     * @param array<string, mixed>|null $previous what the entry holds now (for the lock rules)
     * @param list<string>              $ids      section ids
     * @return array<string, array{html?: string, error?: string, missing?: bool}>
     */
    public function render(array $tree, ?array $previous, array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids, fn ($id) => is_string($id) && $id !== '')));
        $index = [];
        foreach (PageTree::sections($tree) as $i => $section) {
            if (is_string($section['id'] ?? null)) {
                $index[$i] = $section['id'];
            }
        }
        $blocked = [];
        foreach ($this->validator->lockIssues($tree, $previous) as $issue) {
            if (preg_match('#^/sections/(\d+)#', (string) $issue->pointer, $m) === 1 && isset($index[(int) $m[1]])) {
                $blocked[$index[(int) $m[1]]] ??= $issue->message;
            }
        }
        $wanted = array_values(array_filter($ids, fn ($id) => ! isset($blocked[$id])));
        $html = $wanted === [] ? [] : ($this->render)($tree, $wanted);
        $out = [];
        foreach ($ids as $id) {
            if (isset($blocked[$id])) {
                $out[$id] = ['error' => $blocked[$id]];
            } elseif (! isset($html[$id])) {
                $out[$id] = ['missing' => true];
            } else {
                $out[$id] = ['html' => $html[$id]];
            }
        }

        return $out;
    }
}
