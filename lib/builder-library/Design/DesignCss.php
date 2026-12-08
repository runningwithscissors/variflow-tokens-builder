<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Design;

use BisonDigital\VariflowBuilder\Library\Grid\Grid;

/**
 * D2: design.json as CSS variables, so the file (and Builder › Design) drives the page, not only
 * the editor's previews. {exp:variflow_builder:design_css}:
 *
 *   :root                      every value, named as Variflow Tokens names it (space.xl →
 *                              --vf-space-xl), and the default scheme's colours
 *   [data-vf-scheme="<name>"]  that scheme's colours: --vf-scheme-surface, -text, -muted, -action,
 *                              and -on-action (white or near-black, whichever reads better on the
 *                              action colour, when it's a hex colour)
 *
 * In the variflow.design cascade layer, so a site's own CSS wins. A scheme colour the file doesn't
 * give is left out (the site's CSS supplies it).
 */
final class DesignCss
{
    public const LAYER = 'variflow.design';
    public const ROLES = ['surface', 'text', 'muted', 'action'];
    private const LIGHT = '#ffffff';
    private const DARK = '#111827';

    public static function css(DesignFile $file): string
    {
        $root = [];
        foreach ($file->tokens as $t) {
            $root[Grid::cssName((string) $t['path'])] = (string) $t['value'];
        }
        $blocks = [];
        foreach ($file->schemes as $name => $scheme) {
            $vars = self::schemeVars($scheme['preview']);
            if ($vars === []) {
                continue;
            }
            if ($name === $file->defaultScheme) {
                $root += $vars;
            }
            $blocks['[data-vf-scheme="' . $name . '"]'] = $vars;
        }
        $out = '';
        if ($root !== []) {
            $out .= ':root{' . self::declarations($root) . '}';
        }
        foreach ($blocks as $selector => $vars) {
            $out .= $selector . '{' . self::declarations($vars) . '}';
        }

        return $out === '' ? '' : '@layer ' . self::LAYER . '{' . $out . "}\n";
    }

    /** @param array<string, ?string> $preview @return array<string, string> */
    private static function schemeVars(array $preview): array
    {
        $vars = [];
        foreach (self::ROLES as $role) {
            if (($preview[$role] ?? null) !== null) {
                $vars['--vf-scheme-' . $role] = (string) $preview[$role];
            }
        }
        $on = isset($preview['action']) ? self::onColour((string) $preview['action']) : null;
        if ($on !== null) {
            $vars['--vf-scheme-on-action'] = $on;
        }

        return $vars;
    }

    /** White or near-black, whichever has more contrast on $hex; null when it isn't a hex colour. */
    public static function onColour(string $hex): ?string
    {
        $l = self::luminance($hex);
        if ($l === null) {
            return null;
        }

        return self::ratio($l, 1.0) >= self::ratio($l, (float) self::luminance(self::DARK)) ? self::LIGHT : self::DARK;
    }

    /** WCAG contrast ratio of two hex colours, or null when either isn't one. */
    public static function contrast(string $a, string $b): ?float
    {
        $la = self::luminance($a);
        $lb = self::luminance($b);

        return $la === null || $lb === null ? null : self::ratio($la, $lb);
    }

    private static function ratio(float $a, float $b): float
    {
        return (max($a, $b) + 0.05) / (min($a, $b) + 0.05);
    }

    /** WCAG relative luminance of #rgb or #rrggbb (#rrggbbaa ignores alpha). */
    private static function luminance(string $hex): ?float
    {
        if (preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6}|[0-9a-f]{8})$/i', trim($hex), $m) !== 1) {
            return null;
        }
        $h = $m[1];
        if (strlen($h) === 3) {
            $h = $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2];
        }
        $c = array_map(function (string $pair): float {
            $v = hexdec($pair) / 255;

            return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        }, [substr($h, 0, 2), substr($h, 2, 2), substr($h, 4, 2)]);

        return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
    }

    /** @param array<string, string> $vars */
    private static function declarations(array $vars): string
    {
        return implode(';', array_map(fn (string $k, string $v) => $k . ':' . $v, array_keys($vars), $vars));
    }
}
