<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Page;

use BisonDigital\VariflowBuilder\Library\Parts\Pattern;

/**
 * What a copy of a locked or structured pattern may change. Field values (the words, links and
 * images) can always change; so can a query component's control values. Beyond that:
 *
 *   locked      nothing else: the same parts, layouts, presets and appearance as the pattern
 *   structured  the same parts and layouts; only the appearance options the pattern lists in
 *               "editable" may differ ("order", B6a: a layout's phone order, is one). With
 *               "swap" (B10) a layout of two or more columns may also be the pattern's mirror:
 *               its columns in reverse order (each compared with its mirrored original, nested
 *               layouts as usual), its spans reversed (a preset or custom spans with the reversed
 *               spans; the grid's presets tell them apart) and its phone order flipped
 *   open        anything (a starting point)
 *
 * Token references are compared by name after renames ($canonical), so a token renamed through
 * Tokens doesn't make a copy differ from its pattern.
 */
final class LockRules
{
    /** @var \Closure(string): string */
    private \Closure $canonical;

    /** @var array<string, list<int>> the grid's presets: name => spans (B10, for "swap") */
    private array $presets = [];

    /** The option a structured pattern lists in "editable" to let copies mirror its layouts (B10). */
    public const SWAP = 'swap';

    /**
     * @param (\Closure(string): string)|null $canonical a reference's current name (renames followed)
     * @param array<string, mixed>|null        $grid      the live build's grid (TokenSource::grid()):
     *                                                    its presets' spans, for a mirrored copy
     *                                                    ("swap"). Without it only custom spans can be
     *                                                    compared reversed.
     */
    public function __construct(?\Closure $canonical = null, ?array $grid = null)
    {
        $this->canonical = $canonical ?? fn (string $ref): string => $ref;
        foreach ((array) ($grid['presets'] ?? []) as $preset) {
            if (is_array($preset) && isset($preset['name'])) {
                $this->presets[(string) $preset['name']] = array_values(array_map('intval', (array) ($preset['spans'] ?? [])));
            }
        }
    }

    /**
     * Differences between a copy and the pattern node it came from: relative pointer => message.
     *
     * @param array<string, mixed> $copy
     * @param array<string, mixed> $original
     * @param list<string>         $editable
     * @return array<string, string>
     */
    public function compare(array $copy, array $original, string $lock, array $editable = []): array
    {
        if ($lock === Pattern::OPEN) {
            return [];
        }
        $out = [];
        $this->structureOnly = false;
        $this->node($copy, $original, '', $lock === Pattern::STRUCTURED ? $editable : [], $out);

        return $out;
    }

    /**
     * Only the structure (parts, layouts, presets, how many items): a "fixed" section shell's
     * layouts, which editors fill in and style but don't rearrange.
     *
     * @return array<string, string>
     */
    public function structure(array $copy, array $original): array
    {
        $out = [];
        $this->structureOnly = true;
        $this->node($copy, $original, '', [], $out);
        $this->structureOnly = false;

        return $out;
    }

    private bool $structureOnly = false;

    /**
     * The licence rule (LicencePolicy, after the trial): the whole page against what the entry
     * held before, as if every section were a locked copy of itself. Only field values and query
     * control values may differ; anything else (sections, layouts, columns and components added,
     * moved or removed; presets, spans and phone order; looks, variants, appearance and tokens;
     * pattern bookkeeping such as detaching) is reported: pointer => message.
     *
     * @param array<string, mixed> $tree
     * @param array<string, mixed> $previous
     * @return array<string, string>
     */
    public function composition(array $tree, array $previous): array
    {
        $a = array_values(PageTree::sections($tree));
        $b = array_values(PageTree::sections($previous));
        if (count($a) !== count($b)) {
            return ['/sections' => sprintf('the saved page has %d section%s; this one has %d. Sections can\'t be added or removed.', count($b), count($b) === 1 ? '' : 's', count($a))];
        }
        $out = [];
        $this->structureOnly = false;
        foreach ($b as $i => $original) {
            $p = "/sections/{$i}";
            $found = [];
            $this->node(self::bare($a[$i], false), self::bare($original, false), $p, [], $found);
            // Anything node() doesn't compare (pattern, lock, patternVersion, detachedFrom, …).
            if ($found === [] && self::bare($a[$i], true) !== self::bare($original, true)) {
                $found[$p] = 'isn\'t what the pattern has here.';
            }
            foreach ($found as $pointer => $message) {
                $out[$pointer] = strtr($message, [
                    'a copy keeps the pattern\'s structure' => 'page layout is locked',
                    'A copy keeps the pattern\'s structure' => 'Page layout is locked',
                    'this copy can\'t change it' => 'page layout is locked',
                    'this copy has' => 'this page has',
                    'the pattern' => 'the saved page',
                ]);
            }
        }

        return $out;
    }

    /** A node without its id and content (fields, query); with $noLooks, without looks and appearance too. */
    private static function bare(mixed $node, bool $noLooks): mixed
    {
        if (! is_array($node)) {
            return $node;
        }
        if (array_is_list($node)) {
            return array_map(fn ($n) => self::bare($n, $noLooks), $node);
        }
        $drop = $noLooks ? ['id', 'fields', 'query', 'look', 'variant', 'appearance'] : ['id', 'fields', 'query'];
        $out = [];
        foreach ($node as $k => $v) {
            if (! in_array($k, $drop, true)) {
                $out[$k] = is_array($v) ? self::bare($v, $noLooks) : $v;
            }
        }
        ksort($out);

        return $out;
    }


    /** @param list<string> $editable @param array<string, string> $out */
    private function node(mixed $copy, mixed $original, string $p, array $editable, array &$out): void
    {
        // B10: a structured pattern with "swap" lets a layout of two or more columns be its
        // mirror. The straight comparison first; the mirror's when it finds fewer differences, or
        // as many with the widths the mirror's (so a mirrored copy's report is about its columns).
        if (! $this->structureOnly && in_array(self::SWAP, $editable, true) && is_array($copy) && is_array($original)
            && is_array($copy['columns'] ?? null) && is_array($original['columns'] ?? null)
            && count($original['columns']) >= 2 && count($copy['columns']) === count($original['columns'])) {
            $found = [];
            $this->one($copy, $original, $p, $editable, $found, false);
            if ($found !== []) {
                $mirror = [];
                $this->one($copy, $original, $p, $editable, $mirror, true);
                $widths = fn (array $diff): bool => isset($diff[$p . '/preset']) || isset($diff[$p . '/spans']);
                if (count($mirror) < count($found) || (count($mirror) === count($found) && $widths($found) && ! $widths($mirror))) {
                    $found = $mirror;
                }
            }
            foreach ($found as $pointer => $message) {
                $out[$pointer] = $message;
            }

            return;
        }
        $this->one($copy, $original, $p, $editable, $out, false);
    }

    /** A layout's spans: its custom spans, else its preset's (the grid's); null when unknown. @return list<int>|null */
    private function spansOf(array $layout): ?array
    {
        $preset = $layout['preset'] ?? null;
        if ($preset === 'custom') {
            return is_array($layout['spans'] ?? null) ? array_values(array_map('intval', $layout['spans'])) : null;
        }

        return is_string($preset) ? ($this->presets[$preset] ?? null) : null;
    }

    /**
     * One node against the pattern's. $mirrored (B10, "swap"): a layout against the pattern's
     * mirror (the columns and spans reversed, the phone order flipped).
     *
     * @param list<string> $editable @param array<string, string> $out
     */
    private function one(mixed $copy, mixed $original, string $p, array $editable, array &$out, bool $mirrored): void
    {
        if (! is_array($copy) || ! is_array($original)) {
            if ($copy !== $original) {
                $out[$p] = 'isn\'t what the pattern has here.';
            }

            return;
        }
        foreach ($mirrored ? ['section', 'type'] : ['section', 'type', 'preset'] as $key) {
            if (($copy[$key] ?? null) !== ($original[$key] ?? null)) {
                $out[$p . '/' . $key] = sprintf('is %s in the pattern; a copy keeps the pattern\'s structure.', json_encode($original[$key] ?? null, JSON_UNESCAPED_SLASHES));

                return;
            }
        }
        if ($mirrored) {
            // The mirror's widths: the pattern's spans reversed, as a preset or as custom spans.
            $want = $this->spansOf($original);
            $have = $this->spansOf($copy);
            if ($want === null || $have === null || $have !== array_reverse($want)) {
                $out[$p . '/preset'] = sprintf('is %s in the pattern%s; a copy keeps the pattern\'s structure or mirrors it.', json_encode($original['preset'] ?? null, JSON_UNESCAPED_SLASHES), $want === null ? '' : ' (mirrored: ' . implode(' / ', array_reverse($want)) . ')');

                return;
            }
        } elseif (($copy['spans'] ?? null) !== ($original['spans'] ?? null)) {
            // Custom spans (B4) are structure, like the preset.
            $out[$p . '/spans'] = sprintf('is %s in the pattern; a copy keeps the pattern\'s structure.', json_encode($original['spans'] ?? null, JSON_UNESCAPED_SLASHES));

            return;
        }
        // A layout's phone order is appearance (B6a): a structured copy may change it when its
        // pattern lists "order" in editable. A mirror flips it (B10: what was on top stays on top).
        $order = $original['order'] ?? null;
        if ($mirrored) {
            $order = $order === 'reverse' ? null : 'reverse';
        }
        if (($copy['order'] ?? null) !== $order && ! $this->structureOnly && ! in_array('order', $editable, true)) {
            $out[$p . '/order'] = sprintf('is %s in the pattern%s%s.', json_encode($original['order'] ?? 'in order'), $mirrored ? ' (a mirrored copy flips it)' : '', $editable === [] ? '; this copy can\'t change it' : ' (editable here: ' . implode(', ', $editable) . ')');
        }
        foreach ($this->structureOnly ? [] : ['look', 'variant'] as $key) {
            if (! in_array($key, $editable, true) && $this->ref($copy[$key] ?? null) !== $this->ref($original[$key] ?? null)) {
                $out[$p . '/' . $key] = sprintf('is %s in the pattern%s.', json_encode($original[$key] ?? 'its default', JSON_UNESCAPED_SLASHES), $editable === [] ? '; this copy can\'t change it' : ' (editable here: ' . implode(', ', $editable) . ')');
            }
        }
        $a = is_array($copy['appearance'] ?? null) && ! $this->structureOnly ? $copy['appearance'] : [];
        $b = is_array($original['appearance'] ?? null) && ! $this->structureOnly ? $original['appearance'] : [];
        foreach (array_unique(array_merge(array_keys($a), array_keys($b))) as $name) {
            if (! in_array((string) $name, $editable, true) && $this->ref($a[$name] ?? null) !== $this->ref($b[$name] ?? null)) {
                $out[$p . '/appearance/' . $name] = sprintf('is %s in the pattern%s.', json_encode($b[$name] ?? 'its default', JSON_UNESCAPED_SLASHES), $editable === [] ? '; this copy can\'t change it' : ' (editable here: ' . implode(', ', $editable) . ')');
            }
        }
        foreach (['layouts', 'children'] as $key) {
            $this->list($copy[$key] ?? [], $original[$key] ?? [], $p . '/' . $key, $editable, $out);
        }
        if (array_key_exists('columns', $copy) || array_key_exists('columns', $original)) {
            $ca = (array) ($copy['columns'] ?? []);
            $cb = (array) ($original['columns'] ?? []);
            if (count($ca) !== count($cb)) {
                $out[$p . '/columns'] = sprintf('has %d columns in the pattern.', count($cb));

                return;
            }
            $ca = array_values($ca);
            $cb = array_values($cb);
            $n = count($cb);
            foreach ($cb as $c => $items) {
                // Mirrored: the copy's column c holds what the pattern's column n-1-c holds.
                $this->list($ca[$c] ?? [], $mirrored ? $cb[$n - 1 - $c] : $items, "{$p}/columns/{$c}", $editable, $out);
            }
        }
    }

    /** @param list<string> $editable @param array<string, string> $out */
    private function list(mixed $copy, mixed $original, string $p, array $editable, array &$out): void
    {
        $a = is_array($copy) ? array_values($copy) : [];
        $b = is_array($original) ? array_values($original) : [];
        if (count($a) !== count($b)) {
            $out[$p] = sprintf('holds %d item%s in the pattern; this copy has %d. A copy keeps the pattern\'s structure.', count($b), count($b) === 1 ? '' : 's', count($a));

            return;
        }
        foreach ($b as $i => $item) {
            $this->node($a[$i], $item, "{$p}/{$i}", $editable, $out);
        }
    }

    private function ref(mixed $v): mixed
    {
        return is_string($v) && trim($v) !== '' ? ($this->canonical)(trim($v)) : $v;
    }
}
