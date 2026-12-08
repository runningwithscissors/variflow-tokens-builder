<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Edit;

/**
 * A line diff for comparing a revision, or the files on disk, with another version: the changed
 * lines with a few lines of context around them. Longest common subsequence, so it's exact for
 * part-sized files; past MAX_CELLS (two very long files) it shows everything as replaced.
 */
final class LineDiff
{
    public const MAX_CELLS = 4_000_000;

    /**
     * @return list<array{op: string, line: string, a: ?int, b: ?int}> op is " " (same), "-" (only in $a) or "+" (only in $b); a and b are 1-based line numbers
     */
    public static function lines(?string $a, ?string $b): array
    {
        $x = self::split($a);
        $y = self::split($b);
        $n = count($x);
        $m = count($y);
        $out = [];
        if ($n * $m > self::MAX_CELLS) {
            foreach ($x as $i => $line) {
                $out[] = ['op' => '-', 'line' => $line, 'a' => $i + 1, 'b' => null];
            }
            foreach ($y as $j => $line) {
                $out[] = ['op' => '+', 'line' => $line, 'a' => null, 'b' => $j + 1];
            }

            return $out;
        }
        // Lengths of the LCS of x[i..] and y[j..], one row at a time from the end.
        $len = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
        for ($i = $n - 1; $i >= 0; $i--) {
            for ($j = $m - 1; $j >= 0; $j--) {
                $len[$i][$j] = $x[$i] === $y[$j] ? $len[$i + 1][$j + 1] + 1 : max($len[$i + 1][$j], $len[$i][$j + 1]);
            }
        }
        $i = 0;
        $j = 0;
        while ($i < $n || $j < $m) {
            if ($i < $n && $j < $m && $x[$i] === $y[$j]) {
                $out[] = ['op' => ' ', 'line' => $x[$i], 'a' => $i + 1, 'b' => $j + 1];
                $i++;
                $j++;
            } elseif ($i < $n && ($j >= $m || $len[$i + 1][$j] >= $len[$i][$j + 1])) {
                // Removed lines before added ones, as diffs read.
                $out[] = ['op' => '-', 'line' => $x[$i], 'a' => $i + 1, 'b' => null];
                $i++;
            } else {
                $out[] = ['op' => '+', 'line' => $y[$j], 'a' => null, 'b' => $j + 1];
                $j++;
            }
        }

        return $out;
    }

    /**
     * The changes in hunks with $context unchanged lines around them; an empty list when the
     * texts are the same.
     *
     * @return list<list<array{op: string, line: string, a: ?int, b: ?int}>>
     */
    public static function hunks(?string $a, ?string $b, int $context = 3): array
    {
        $lines = self::lines($a, $b);
        $keep = [];
        foreach ($lines as $k => $l) {
            if ($l['op'] !== ' ') {
                for ($c = max(0, $k - $context); $c <= min(count($lines) - 1, $k + $context); $c++) {
                    $keep[$c] = true;
                }
            }
        }
        $hunks = [];
        $current = [];
        $last = null;
        foreach (array_keys($keep) as $k) {
            if ($last !== null && $k !== $last + 1) {
                $hunks[] = $current;
                $current = [];
            }
            $current[] = $lines[$k];
            $last = $k;
        }
        if ($current !== []) {
            $hunks[] = $current;
        }

        return $hunks;
    }

    /** @return list<string> */
    private static function split(?string $text): array
    {
        if ($text === null || $text === '') {
            return [];
        }

        return explode("\n", rtrim(str_replace("\r\n", "\n", $text), "\n"));
    }
}
