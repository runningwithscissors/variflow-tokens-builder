<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Page;

use BisonDigital\VariflowBuilder\Library\Parts\PartSet;

/**
 * Readable names for places in a page, for messages and the usage list:
 * "Section 2 (Call to action) › layout 1 (8/4) › column 2 › Card › look".
 */
final class NodeNames
{
    public function __construct(private readonly ?PartSet $set = null)
    {
    }

    /** The node (and key) a JSON pointer names. */
    public function describe(array $tree, string $pointer): string
    {
        $segments = array_slice(explode('/', $pointer), 1);
        $out = [];
        $node = $tree;
        $i = 0;
        $n = count($segments);
        while ($i < $n) {
            $s = $segments[$i];
            if ($s === 'sections' && isset($segments[$i + 1])) {
                $k = $segments[$i + 1];
                $node = $node['sections'][$k] ?? null;
                $out[] = $this->sectionName(is_array($node) ? $node : [], (int) $k + 1);
                $i += 2;
                continue;
            }
            if ($s === 'layouts' && isset($segments[$i + 1])) {
                $k = $segments[$i + 1];
                $node = is_array($node) ? ($node['layouts'][$k] ?? null) : null;
                $out[] = sprintf('layout %d (%s)', (int) $k + 1, self::preset($node));
                $i += 2;
                continue;
            }
            if ($s === 'columns' && isset($segments[$i + 1])) {
                $c = $segments[$i + 1];
                $out[] = 'column ' . ((int) $c + 1);
                $column = is_array($node) ? ($node['columns'][$c] ?? null) : null;
                $i += 2;
                if (isset($segments[$i]) && ctype_digit($segments[$i])) {
                    $node = is_array($column) ? ($column[$segments[$i]] ?? null) : null;
                    $out[] = $this->itemLabel($node, (int) $segments[$i]);
                    $i++;
                }
                continue;
            }
            if ($s === 'children' && isset($segments[$i + 1])) {
                $k = $segments[$i + 1];
                $node = is_array($node) ? ($node['children'][$k] ?? null) : null;
                $out[] = $this->itemLabel($node, (int) $k);
                $i += 2;
                continue;
            }
            // A key on the node: look, fields/text, appearance/space_above, query/topic.
            if ($out === []) {
                $out[] = 'The page';
            }
            $out[] = implode(' ', array_slice($segments, $i));
            break;
        }

        return $out === [] ? 'The page' : implode(' › ', $out);
    }

    /**
     * "Section 2 (Call to action)"; B5.5: "Section 1" when the shell's label says no more than
     * that (Fernhaven's band is labelled "Section"), and "Section 1 (from Newsletter)" for such a
     * shell's pattern copy.
     */
    public function sectionName(array $section, int $n): string
    {
        $name = (string) ($section['section'] ?? '?');
        $label = $this->set?->section($name)?->label ?? $name;
        $from = $this->patternLabel($section);
        if (self::isGeneric($label, 'Section', $name)) {
            return $from === null ? self::numbered('Section', $n, '') : sprintf('Section %d (from %s)', $n, $from);
        }

        return self::numbered('Section', $n, $from === null ? $label : $label . ', from ' . $from);
    }

    /**
     * B5.5: "Section 1", or "Section 1 (Call to action)"; the same rule for items ("Card 2", not
     * "Card 2 (Card)"): the label in brackets only when it says more than the word.
     */
    public static function numbered(string $word, int $n, string $label, string $type = ''): string
    {
        return self::isGeneric($label, $word, $type) ? sprintf('%s %d', $word, $n) : sprintf('%s %d (%s)', $word, $n, $label);
    }

    /**
     * A label that names nothing more than its kind: "", or the word itself in any case
     * ("Section", "SECTION"; for a part whose own name is the word, "section", its name). A
     * label that names the part ("Hero" for hero) says more, and stays.
     */
    public static function isGeneric(string $label, string $word, string $type = ''): bool
    {
        $l = strtolower(trim($label));

        return $l === '' || $l === strtolower($word) || ($type !== '' && strtolower($type) === strtolower($word) && $l === strtolower($type));
    }

    private function patternLabel(array $section): ?string
    {
        if (! is_string($section['pattern'] ?? null)) {
            return null;
        }
        foreach ($this->set?->patterns() ?? [] as $p) {
            if ($p->name === $section['pattern']) {
                return $p->label;
            }
        }

        return $section['pattern'];
    }

    /** "Hero", or "Hero, from Home hero" for a pattern's copy (unless $pattern is false). */
    public function sectionLabel(array $section, bool $pattern = true): string
    {
        $name = (string) ($section['section'] ?? '?');
        $label = $this->set?->section($name)?->label ?? $name;
        if ($pattern && is_string($section['pattern'] ?? null)) {
            $found = null;
            foreach ($this->set?->patterns() ?? [] as $p) {
                if ($p->name === $section['pattern']) {
                    $found = $p;
                }
            }
            $label .= ', from ' . ($found?->label ?? $section['pattern']);
        }

        return $label;
    }

    /** A component's label ("Card"), or "layout (3-across)". */
    public function itemLabel(mixed $node, int $index = 0): string
    {
        if (PageTree::isLayout($node)) {
            return sprintf('layout (%s)', self::preset($node));
        }
        if (PageTree::isComponent($node) && is_string($node['type'])) {
            return $this->set?->component($node['type'])?->label ?? $node['type'];
        }

        return 'item ' . ($index + 1);
    }

    /** A layout's preset for a name: "8/4", or custom spans as "custom 7/5". */
    private static function preset(mixed $node): string
    {
        if (! is_array($node) || ! is_string($node['preset'] ?? null)) {
            return '?';
        }
        if ($node['preset'] === 'custom' && is_array($node['spans'] ?? null)) {
            return 'custom ' . implode('/', array_map(fn ($s) => is_scalar($s) ? (string) $s : '?', $node['spans']));
        }

        return $node['preset'];
    }
}
