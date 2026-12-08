<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Tokens;

/**
 * S1: what checks call the design values they're checked against: "the live build" (Variflow
 * Tokens) or "design.json" (no Tokens: DesignTokens), and where to add something missing.
 */
final class Where
{
    public static function design(?TokenSource $tokens): bool
    {
        return $tokens instanceof DesignTokens;
    }

    /** "the live build" or "design.json". */
    public static function of(?TokenSource $tokens): string
    {
        return self::design($tokens) ? 'design.json' : 'the live build';
    }

    /** "The live build" or "design.json". */
    public static function cap(?TokenSource $tokens): string
    {
        return self::design($tokens) ? 'design.json' : 'The live build';
    }

    /** "the token file" or "design.json". */
    public static function file(?TokenSource $tokens): string
    {
        return self::design($tokens) ? 'design.json' : 'the token file';
    }
}
