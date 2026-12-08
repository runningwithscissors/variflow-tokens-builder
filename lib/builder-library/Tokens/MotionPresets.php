<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Tokens;

use BisonDigital\VariflowBuilder\Library\Parts\Control;

/**
 * M3 (1.2.0): the live build's motion presets as Builder uses them, from TokenSource::motion()
 * (Integration API 7). Null means Tokens is older than API 7: no motion controls, no motion
 * output, and nothing about motion is checked.
 */
final class MotionPresets
{
    /** The preset kind each motion control offers. */
    public const KINDS = [Control::ENTRANCE => 'entrance', Control::INTERACTION => 'interaction'];

    /**
     * The presets by name, or one kind's ("entrance", "interaction"); null below API 7.
     *
     * @return array<string, array<string, mixed>>|null
     */
    public static function of(?TokenSource $tokens, ?string $kind = null): ?array
    {
        $all = $tokens?->motion();
        if ($all === null) {
            return null;
        }
        $out = [];
        foreach ($all as $p) {
            if ($kind === null || ($p['kind'] ?? null) === $kind) {
                $out[(string) $p['name']] = $p;
            }
        }

        return $out;
    }

    /** "motion:rise" → "rise"; anything else ("none", "", a token) → null. */
    public static function name(mixed $value): ?string
    {
        return is_string($value) && str_starts_with($value, 'motion:') && strlen($value) > 7 ? substr($value, 7) : null;
    }

    /**
     * A node's preset for an entrance or interaction control: its stored value ("motion:rise",
     * or "none"), else the control's default. The preset's name, or null for none.
     *
     * @param array<string, mixed> $appearance
     */
    public static function chosen(Control $control, array $appearance): ?string
    {
        $v = $appearance[$control->name] ?? null;
        if ($v === Control::NONE) {
            return null;
        }
        if (is_string($v) && $v !== '') {
            return self::name($v);
        }

        return $control->default === Control::NONE || $control->default === '' ? null : $control->default;
    }

    /** A node's stagger: its stored true or false, else the control's default. @param array<string, mixed> $appearance */
    public static function staggered(Control $control, array $appearance): bool
    {
        $v = $appearance[$control->name] ?? null;

        return is_bool($v) ? $v : $control->default !== '';
    }
}
