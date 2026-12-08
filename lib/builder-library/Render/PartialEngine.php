<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Render;

/**
 * Parses a partial with Builder's variables. In EE it's the template parser (variables, pairs,
 * dates with format="", conditionals); the tests use a small stand-in. Values arrive escaped
 * (EE tag braces too); a pair's value is a list of rows.
 */
interface PartialEngine
{
    /** @param array<string, string|list<array<string, mixed>>> $vars */
    public function render(string $source, array $vars): string;

    /** Why the partial can't be parsed (a broken conditional), or null. Checked once per partial. */
    public function problem(string $source): ?string;
}
