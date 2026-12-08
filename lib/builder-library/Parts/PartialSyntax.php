<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Parts;

/**
 * How a CMS's partials are written, for what Builder checks in a partial's text before rendering
 * it: the file extension, comments, and where Builder's helpers ({vfb:attrs}, {vfb:content},
 * {vfb:enter} …) sit. ExpressionEngine: <name>.section.html with {vfb:content}; Craft:
 * <name>.section.twig with {{ vfb.content }}.
 *
 * Helpers are named as EE writes them ("vfb:content"); Twig reads the same name as a path
 * ("vfb.content"). Rendering itself is the PartialEngine's.
 */
final class PartialSyntax
{
    private function __construct(public readonly string $ext, private readonly bool $twig)
    {
    }

    public static function ee(): self
    {
        return new self('html', false);
    }

    public static function twig(): self
    {
        return new self('twig', true);
    }

    /** "hero.section" + this syntax's extension. */
    public function partialFor(string $stem): string
    {
        return $stem . '.' . $this->ext;
    }

    /** Whether the partial puts $helper ("vfb:content") somewhere. */
    public function uses(string $source, string $helper): bool
    {
        return $this->twig ? preg_match($this->twigPattern($helper), $source) === 1 : str_contains($source, '{' . $helper . '}');
    }

    /** Take out $helper where it prints nothing, with the space before it (no double spaces in a tag). */
    public function dropEmpty(string $source, string $helper): string
    {
        return $this->twig
            ? (string) preg_replace('/\s' . substr($this->twigPattern($helper), 1, -1) . '/', '', $source)
            : str_replace(' {' . $helper . '}', '', $source);
    }

    /** Whether the partial outputs image field $field's alt text. */
    public function usesAlt(string $source, string $field): bool
    {
        $name = preg_quote($field, '/');

        return $this->twig
            ? preg_match('/\bvfb\.field\.' . $name . '\.alt\b/', $source) === 1
            : preg_match('/\{(?:vfb:field:)?' . $name . ':alt\}/', $source) === 1;
    }

    /** The partial without its comments ({!-- … --} in EE, {# … #} in Twig). */
    public function stripComments(string $source): string
    {
        return (string) preg_replace($this->twig ? '/\{#.*?#\}/s' : '/\{!--.*?--\}/s', '', $source);
    }

    /** {{ vfb.content }}, with or without whitespace control and filters such as |raw. */
    private function twigPattern(string $helper): string
    {
        return '/\{\{-?\s*' . preg_quote(str_replace(':', '.', $helper), '/') . '(?:\s*\|\s*raw)?\s*-?\}\}/';
    }
}
