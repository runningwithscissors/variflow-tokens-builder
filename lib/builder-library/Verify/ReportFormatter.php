<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Verify;

use BisonDigital\VariflowBuilder\Library\Parts\Issue;

/**
 * Plain-text output for variflow:builder:verify, laid out as variflow:verify's: the site and a
 * headline, errors grouped by code, then warnings and notes. Each issue ends with (file:line).
 */
final class ReportFormatter
{
    public function __construct(private readonly int $maxWarnings = 50)
    {
    }

    /** @return list<string> */
    public function lines(VerifyResult $result, bool $strict = false): array
    {
        $lines = [sprintf('[%s] %s', $result->site, $result->headline($strict))];
        if ($result->cantRun !== null) {
            return $lines;
        }
        $grouped = [];
        foreach ($result->errors() as $issue) {
            $grouped[$issue->code][] = $issue;
        }
        foreach ($grouped as $code => $issues) {
            $lines[] = sprintf('  Error · %s (%d)', $code, count($issues));
            foreach ($issues as $issue) {
                $lines[] = '    ' . $issue->message . self::where($issue);
            }
        }
        $warnings = $result->warnings();
        if ($warnings !== []) {
            $lines[] = sprintf('  %d warning%s', count($warnings), count($warnings) === 1 ? '' : 's');
            foreach (array_slice($warnings, 0, $this->maxWarnings) as $issue) {
                $lines[] = '    ' . $issue->code . ': ' . $issue->message . self::where($issue);
            }
            if (count($warnings) > $this->maxWarnings) {
                $lines[] = sprintf('    … and %d more (use --json for all)', count($warnings) - $this->maxWarnings);
            }
        }
        $set = $result->parts;
        if ($set !== null && $set->exists) {
            $lines[] = sprintf('  Parts: %d section%s, %d component%s, %d pattern%s in %s', ...self::counts($set->sections(), $set->components(), $set->patterns()), ...[$set->folder]);
        }
        foreach (array_merge($set?->notes ?? [], $result->notes) as $note) {
            $lines[] = '  Note: ' . $note;
        }

        return $lines;
    }

    private static function where(Issue $issue): string
    {
        $where = $issue->where();

        return $where === '' ? '' : " ({$where})";
    }

    /** @return list<int|string> */
    private static function counts(array ...$lists): array
    {
        $out = [];
        foreach ($lists as $list) {
            $out[] = count($list);
            $out[] = count($list) === 1 ? '' : 's';
        }

        return $out;
    }
}
