<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Render;

use BisonDigital\VariflowBuilder\Library\Parts\Part;
use BisonDigital\VariflowBuilder\Library\Parts\PartialSyntax;

/**
 * The partials beside the schemas, read once per request and prepared: EE comments
 * ({!-- … --}) removed and, for the front end, Builder's own data-vfb-* attributes (the
 * data-vfb-field markers the live canvas uses) taken out, so none reach visitors. Each partial is
 * checked with the engine once; a broken one is reported (problem()) and renders nothing.
 */
final class Partials
{
    /** @var array<string, array{source: ?string, problem: ?string}> */
    private array $cache = [];

    private readonly PartialSyntax $syntax;

    public function __construct(private readonly string $folder, private readonly PartialEngine $engine, ?PartialSyntax $syntax = null)
    {
        $this->syntax = $syntax ?? PartialSyntax::ee();
    }

    public function syntax(): PartialSyntax
    {
        return $this->syntax;
    }

    /** The prepared source, or null when the partial is missing or broken (see problem()). */
    public function source(Part $part, bool $preview): ?string
    {
        return $this->entry($part, $preview)['source'];
    }

    public function problem(Part $part, bool $preview = false): ?string
    {
        return $this->entry($part, $preview)['problem'];
    }

    /** @return array{source: ?string, problem: ?string} */
    private function entry(Part $part, bool $preview): array
    {
        $key = $part->kind() . ':' . $part->name . ($preview ? ':p' : '');
        if (isset($this->cache[$key])) {
            return $this->cache[$key];
        }
        $path = $part->partial === null ? null : rtrim($this->folder, '/') . '/' . $part->partial;
        if ($path === null || ! is_file($path)) {
            return $this->cache[$key] = ['source' => null, 'problem' => sprintf('%s has no partial (%s).', $part->name, $part->partial ?? $this->syntax->partialFor($part->name . '.' . $part->kind()))];
        }
        $source = self::prepare((string) file_get_contents($path), $preview, $this->syntax);
        $problem = $this->engine->problem($source);

        return $this->cache[$key] = $problem === null
            ? ['source' => $source, 'problem' => null]
            : ['source' => null, 'problem' => sprintf('%s can\'t be parsed: %s', $part->partial, $problem)];
    }

    /** Comments out; data-vfb-* attributes out unless previewing. */
    public static function prepare(string $html, bool $preview, ?PartialSyntax $syntax = null): string
    {
        $html = ($syntax ?? PartialSyntax::ee())->stripComments($html);
        if (! $preview) {
            $html = (string) preg_replace('/\s+data-vfb-[a-z0-9-]+(?:\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>"\']+))?/i', '', $html);
        }

        return trim($html);
    }
}
