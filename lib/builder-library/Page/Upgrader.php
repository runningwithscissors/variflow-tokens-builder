<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Page;

/**
 * Brings a stored tree up to PageTree::VERSION, one step at a time. Each migration takes a tree
 * of version n and returns version n + 1. There's only v1 so far, so the built-in list is empty;
 * a tree without "v" is v1 (B0's provisional trees had none). A tree newer than this release
 * is left alone: the validator refuses to save over it.
 */
final class Upgrader
{
    /** @param array<int, \Closure(array<string, mixed>): array<string, mixed>> $migrations from version => migration */
    public function __construct(private readonly array $migrations = [])
    {
    }

    /** @param array<string, mixed> $tree @return array<string, mixed> */
    public function upgrade(array $tree): array
    {
        $v = $tree['v'] ?? 1;
        if (! is_int($v) || $v < 1) {
            return $tree; // the validator reports it
        }
        $target = max(PageTree::VERSION, $this->migrations === [] ? 1 : max(array_keys($this->migrations)) + 1);
        while ($v < $target && isset($this->migrations[$v])) {
            $tree = ($this->migrations[$v])($tree);
            $tree['v'] = ++$v;
        }
        if (! array_key_exists('v', $tree)) {
            $tree = ['v' => 1] + $tree;
        }

        return $tree;
    }
}
