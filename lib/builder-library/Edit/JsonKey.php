<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Edit;

/**
 * B9: one top-level key of a part's settings (its .json file) set or removed in the file's text,
 * leaving everything else as the developer wrote it (indents, key order, comments in "$comment").
 * Builder › Parts › Edit's Thumbnail control saves "thumbnail" this way, through PartEditor (checked,
 * with a revision), as if it had been typed.
 */
final class JsonKey
{
    /**
     * $json with top-level $key set to $value (a string, an int, or null to remove it). A new key
     * goes after the first of $after the object has (else after its last key), indented like the
     * others.
     *
     * @param list<string> $after
     * @throws \InvalidArgumentException when $json isn't a JSON object
     */
    public static function set(string $json, string $key, string|int|null $value, array $after = []): string
    {
        $decoded = json_decode($json, false);
        if (json_last_error() !== JSON_ERROR_NONE || ! $decoded instanceof \stdClass) {
            throw new \InvalidArgumentException('The settings aren\'t a JSON object, so the key can\'t be set: fix them in the Settings tab first.');
        }
        $members = self::members($json);
        $encoded = $value === null ? null : json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $i = self::index($members, $key);
        if ($i !== null) {
            $m = $members[$i];
            if ($encoded !== null) {
                return substr($json, 0, $m['valueStart']) . $encoded . substr($json, $m['end']);
            }
            // Remove the member and one comma: the one after it, or (the last member) the one before.
            $next = self::skip($json, $m['end']);
            if (($json[$next] ?? '') === ',') {
                $from = self::lineStart($json, $m['start']);

                return substr($json, 0, $from) . substr($json, self::lineEnd($json, $next + 1));
            }
            if ($i === 0) {
                return substr($json, 0, $m['start']) . substr($json, self::skip($json, $m['end']));
            }
            $prev = $members[$i - 1]['end'];

            return substr($json, 0, $prev) . substr($json, $m['end']);
        }
        if ($encoded === null) {
            return $json;
        }
        $member = json_encode($key, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . ': ' . $encoded;
        if ($members === []) {
            $open = strpos($json, '{');

            return substr($json, 0, $open + 1) . "\n  " . $member . "\n" . ltrim(substr($json, $open + 1));
        }
        $at = null;
        foreach ($after as $a) {
            if (($j = self::index($members, $a)) !== null) {
                $at = $j;
                break;
            }
        }
        $at ??= count($members) - 1;
        $indent = self::indent($json, $members[$at]['start']);
        $end = $members[$at]['end'];
        if ($at === count($members) - 1) {
            return substr($json, 0, $end) . ",\n" . $indent . $member . substr($json, $end);
        }
        // After a member that has a comma: the new one takes its own line before the next.
        $comma = self::skip($json, $end);

        return substr($json, 0, $comma + 1) . "\n" . $indent . $member . ',' . substr($json, $comma + 1);
    }

    /**
     * The object's top-level members: name, where the member starts (its key's quote), where its
     * value starts and where it ends.
     *
     * @return list<array{name: string, start: int, valueStart: int, end: int}>
     */
    private static function members(string $json): array
    {
        $out = [];
        $n = strlen($json);
        $i = self::skip($json, 0);
        if (($json[$i] ?? '') !== '{') {
            return [];
        }
        $i++;
        while ($i < $n) {
            $i = self::skip($json, $i);
            if (($json[$i] ?? '') === '}') {
                break;
            }
            if (($json[$i] ?? '') === ',') {
                $i++;
                continue;
            }
            $start = $i;
            $keyEnd = self::stringEnd($json, $i);
            $name = (string) json_decode(substr($json, $start, $keyEnd - $start));
            $i = self::skip($json, $keyEnd);
            $i++; // the colon
            $valueStart = self::skip($json, $i);
            $end = self::valueEnd($json, $valueStart);
            $out[] = ['name' => $name, 'start' => $start, 'valueStart' => $valueStart, 'end' => $end];
            $i = $end;
        }

        return $out;
    }

    /** @param list<array{name: string}> $members */
    private static function index(array $members, string $key): ?int
    {
        foreach ($members as $i => $m) {
            if ($m['name'] === $key) {
                return $i;
            }
        }

        return null;
    }

    private static function skip(string $json, int $i): int
    {
        $n = strlen($json);
        while ($i < $n && ctype_space($json[$i])) {
            $i++;
        }

        return $i;
    }

    /** The offset just after the string starting at $i (its opening quote). */
    private static function stringEnd(string $json, int $i): int
    {
        $n = strlen($json);
        for ($j = $i + 1; $j < $n; $j++) {
            if ($json[$j] === '\\') {
                $j++;
            } elseif ($json[$j] === '"') {
                return $j + 1;
            }
        }

        return $n;
    }

    /** The offset just after the value starting at $i. */
    private static function valueEnd(string $json, int $i): int
    {
        $n = strlen($json);
        if (($json[$i] ?? '') === '"') {
            return self::stringEnd($json, $i);
        }
        $depth = 0;
        for ($j = $i; $j < $n; $j++) {
            $c = $json[$j];
            if ($c === '"') {
                $j = self::stringEnd($json, $j) - 1;
            } elseif ($c === '{' || $c === '[') {
                $depth++;
            } elseif ($c === '}' || $c === ']') {
                if ($depth === 0) {
                    return self::trimEnd($json, $i, $j);
                }
                $depth--;
                if ($depth === 0) {
                    return $j + 1;
                }
            } elseif ($c === ',' && $depth === 0) {
                return self::trimEnd($json, $i, $j);
            }
        }

        return $n;
    }

    private static function trimEnd(string $json, int $from, int $to): int
    {
        while ($to > $from && ctype_space($json[$to - 1])) {
            $to--;
        }

        return $to;
    }

    private static function lineStart(string $json, int $i): int
    {
        $j = $i;
        while ($j > 0 && ($json[$j - 1] === ' ' || $json[$j - 1] === "\t")) {
            $j--;
        }

        return $j > 0 && $json[$j - 1] === "\n" ? $j : $i;
    }

    /** After a comma: the end of its line when nothing else is on it (the newline included). */
    private static function lineEnd(string $json, int $i): int
    {
        $j = $i;
        while ($j < strlen($json) && ($json[$j] === ' ' || $json[$j] === "\t")) {
            $j++;
        }

        return ($json[$j] ?? '') === "\n" ? $j + 1 : $i;
    }

    private static function indent(string $json, int $i): string
    {
        $start = self::lineStart($json, $i);

        return $start === $i && ($i === 0 || $json[$i - 1] !== "\n") ? '  ' : substr($json, $start, $i - $start);
    }
}
