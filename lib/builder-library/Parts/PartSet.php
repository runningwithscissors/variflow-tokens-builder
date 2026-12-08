<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Parts;

/**
 * A site's parts as the loader read them: the typed parts that parsed, every structural issue, and
 * notes (a missing folder is a note, not an error). B7: the site's icons (icons/*.svg, cleaned;
 * those refused aren't here) and the Library's group order (groups.json, or none).
 */
final class PartSet
{
    /**
     * @param list<Part>   $parts
     * @param list<Issue>  $issues
     * @param list<string> $notes
     * @param array<string, SiteIcon> $icons  B7: by name
     * @param list<string>|null       $groups B7: groups.json's order, or null without one
     */
    public function __construct(
        public readonly string $site,
        public readonly string $folder,
        public readonly bool $exists,
        public readonly array $parts = [],
        public readonly array $issues = [],
        public readonly array $notes = [],
        public readonly array $icons = [],
        public readonly ?array $groups = null,
    ) {
    }

    /** B7: a site icon that's usable (cleaned), or null. */
    public function icon(string $name): ?SiteIcon
    {
        return $this->icons[$name] ?? null;
    }

    /** @return list<Section> */
    public function sections(): array
    {
        return array_values(array_filter($this->parts, fn (Part $p) => $p instanceof Section));
    }

    /** @return list<Component> */
    public function components(): array
    {
        return array_values(array_filter($this->parts, fn (Part $p) => $p instanceof Component));
    }

    /** @return list<Pattern> */
    public function patterns(): array
    {
        return array_values(array_filter($this->parts, fn (Part $p) => $p instanceof Pattern));
    }

    public function section(string $name): ?Section
    {
        foreach ($this->sections() as $s) {
            if ($s->name === $name) {
                return $s;
            }
        }

        return null;
    }

    public function component(string $name): ?Component
    {
        foreach ($this->components() as $c) {
            if ($c->name === $name) {
                return $c;
            }
        }

        return null;
    }

    /** The same set with more issues (the live pass's). @param list<Issue> $issues */
    public function with(array $issues): self
    {
        return new self($this->site, $this->folder, $this->exists, $this->parts, array_merge($this->issues, $issues), $this->notes, $this->icons, $this->groups);
    }
}
