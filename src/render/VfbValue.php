<?php

namespace BisonDigital\VariflowBuilder\Craft\render;

use Twig\Markup;

/**
 * A Builder value with children in a Twig partial: prints as its own text and has the children
 * as keys, so {{ vfb.field.image }} is the URL and {{ vfb.field.image.alt }} its alt text. Empty
 * text is false in {% if %} (Twig counts Markup), whatever its children. Values without
 * children are plain strings (TwigEngine).
 */
final class VfbValue extends Markup implements \ArrayAccess, \IteratorAggregate
{
    /** @param array<string, mixed> $children */
    public function __construct(string $text, private readonly array $children = [])
    {
        parent::__construct($text, 'UTF-8');
    }

    /** Every child exists (an unset one is empty), so dev mode's strict Twig doesn't stop on one. */
    public function offsetExists(mixed $offset): bool
    {
        return true;
    }

    public function offsetGet(mixed $offset): mixed
    {
        // A child nobody set is empty, as an unset EE variable is.
        return $this->children[(string) $offset] ?? '';
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        throw new \LogicException('Builder\'s values are read-only.');
    }

    public function offsetUnset(mixed $offset): void
    {
        throw new \LogicException('Builder\'s values are read-only.');
    }

    public function getIterator(): \ArrayIterator
    {
        return new \ArrayIterator($this->children);
    }
}
