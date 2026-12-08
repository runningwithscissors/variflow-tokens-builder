<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Editor;

use BisonDigital\VariflowBuilder\Library\Page\Fixes;
use BisonDigital\VariflowBuilder\Library\Page\PageTree;
use BisonDigital\VariflowBuilder\Library\Page\SavePolicy;
use BisonDigital\VariflowBuilder\Library\Parts\Issue;

/**
 * The validate endpoint's answer: each issue on the deepest node its pointer is inside, by that
 * node's id ("" for the page itself), with the key it's about ("fields/text", "look", "") so the
 * inspector can show it beside the control, and (B5) its kind: "content" or "integrity" (SavePolicy).
 * B6a: with Fixes, an issue that has a one-click fix carries it as `fix` (Page\Fixes).
 */
final class IssueMap
{
    /**
     * @param list<Issue> $issues
     * @return array<string, list<array{message: string, key: string, code: string, kind: string}>>
     */
    public static function byNode(array $tree, array $issues, ?Fixes $fixes = null): array
    {
        $nodes = [];
        foreach (PageTree::walk($tree) as $e) {
            if (is_string($e['node']['id'] ?? null)) {
                $nodes[$e['pointer']] = $e['node']['id'];
            }
        }
        // Longest pointers first, so the deepest node wins.
        uksort($nodes, fn ($a, $b) => strlen($b) <=> strlen($a));
        $out = [];
        foreach ($issues as $issue) {
            $pointer = (string) $issue->pointer;
            $id = '';
            $key = ltrim($pointer, '/');
            foreach ($nodes as $p => $nodeId) {
                if ($pointer === $p || str_starts_with($pointer, $p . '/')) {
                    $id = $nodeId;
                    $key = ltrim(substr($pointer, strlen($p)), '/');
                    break;
                }
            }
            $row = ['message' => $issue->message, 'key' => $key, 'code' => $issue->code, 'kind' => SavePolicy::kind($issue->code)];
            $fix = $fixes?->fixFor($tree, $issue);
            if ($fix !== null) {
                $row['fix'] = $fix;
            }
            $out[$id][] = $row;
        }

        return $out;
    }
}
