<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Render;

/**
 * How wide a column is, in columns of the page grid: its preset's span of the slot the layout
 * sits in. A 6/6 in the 8 of an 8/4 gives two columns of 4. Nested presets multiply down.
 */
final class Spans
{
    /** @param list<int>|null $spans the preset's spans (adding up to $columns), null when unknown */
    public static function column(float $slot, ?array $spans, int $column, int $columns = 12): float
    {
        if ($spans === null || ! isset($spans[$column]) || $columns < 1) {
            return $slot;
        }

        return $slot * $spans[$column] / $columns;
    }

    /**
     * Each column's width for a chain of presets, outermost first: [["8/4", 0], ["6/6", 1]] is
     * the second column of a 6/6 in the 8 of an 8/4.
     *
     * @param array<string, list<int>>      $presets name => spans
     * @param list<array{0: string, 1: int}> $chain
     */
    public static function nested(array $presets, array $chain, int $columns = 12): float
    {
        $slot = (float) $columns;
        foreach ($chain as [$preset, $column]) {
            $slot = self::column($slot, $presets[$preset] ?? null, $column, $columns);
        }

        return $slot;
    }
}
