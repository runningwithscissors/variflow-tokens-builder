<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Parts;

/**
 * Spots a styling value written out instead of named by a token: a colour ("#1e2420",
 * "rgb(…)"), a length ("24px", "1.5rem"), a raw custom property ("var(--x)") or a font stack.
 * Parts style only with tokens, so a schema that holds one fails.
 */
final class FreeValue
{
    /** What $value is ("a colour", "a size", …), or null when it isn't a free styling value. */
    public static function describe(string $value): ?string
    {
        $v = trim($value);

        return match (true) {
            preg_match('/^#(?:[0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/i', $v) === 1,
            preg_match('/^(?:rgba?|hsla?|hwb|lab|lch|oklab|oklch|color|color-mix)\s*\(/i', $v) === 1,
            in_array(strtolower($v), ['transparent', 'currentcolor', 'black', 'white', 'red', 'green', 'blue'], true) => 'a colour',
            preg_match('/^-?(?:\d+|\d*\.\d+)(?:px|rem|em|vh|vw|vmin|vmax|svh|dvh|pt|ch|ex|%|fr)$/i', $v) === 1,
            preg_match('/^(?:calc|clamp|min|max)\s*\(/i', $v) === 1 => 'a size',
            preg_match('/^var\s*\(\s*--/i', $v) === 1 => 'a raw CSS variable',
            preg_match('/,\s*(?:serif|sans-serif|monospace|system-ui|cursive)\s*$/i', $v) === 1 => 'a font stack',
            default => null,
        };
    }
}
