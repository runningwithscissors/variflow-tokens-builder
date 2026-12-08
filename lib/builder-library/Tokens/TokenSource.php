<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Tokens;

/**
 * The live token build of one site, as Builder needs it. In EE it's IntegrationTokens over
 * ee('variflow:Integration'); in tests, a fake. Shapes are the Integration API's (Tokens'
 * docs/DEVELOPERS.md).
 */
interface TokenSource
{
    /** A token, a group of tokens (holding at least one of $type), "scheme:dark" or "button:outline". */
    public function has(string $path, ?string $type = null): bool;

    /** @return list<array{path: string, type: string, label: string, tier: string, value: mixed, deprecated: bool, hidden?: bool}> `hidden` from Integration API 4 */
    public function tokens(string $group, ?string $type = null): array;

    /** The grid and layout presets, or null when the token file has none. @return array<string, mixed>|null */
    public function grid(): ?array;

    /** Component variant groups, or only $group ("component.button" or "button"). @return list<array<string, mixed>> */
    public function variants(?string $group = null): array;

    /**
     * What a Tokens field tag outputs for a reference, with a modifier ("", "value", "name",
     * "handle", "label", "class"): var(--vf-…) for a token, data-vf-scheme="…" for a scheme, the
     * reference for a variant. Renames are followed; nothing for an unknown reference.
     */
    public function output(string $reference, string $modifier = ''): string;

    /**
     * M3 (1.2.0): the build's motion presets (Integration API 7, Tokens 1.5): each {name, ref
     * ("motion:rise"), kind ("entrance" or "interaction"), attribute, label, description, moves,
     * preview}; [] when the build has none. Null when Tokens is older than API 7: Builder then
     * hides its motion controls and outputs no motion.
     *
     * @return list<array<string, mixed>>|null
     */
    public function motion(): ?array;
}
