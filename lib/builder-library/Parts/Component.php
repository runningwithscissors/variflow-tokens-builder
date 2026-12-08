<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Parts;

use BisonDigital\VariflowBuilder\Library\Json\LineMap;

/** A component (*.component.json): something a column holds. A container when `accepts` isn't null. */
final class Component extends Part
{
    /**
     * @param list<Field>                                        $fields
     * @param array<string, Control>                             $controls
     * @param list<string>|null                                  $accepts      container: the components it accepts ("*" for any); null when it isn't one
     * @param array{below: int, name: string, label: string}|null $narrowLayout
     */
    public function __construct(
        string $name,
        string $label,
        string $description,
        ?string $icon,
        int $version,
        string $file,
        ?string $partial,
        array $fields,
        array $controls,
        LineMap $lines,
        public readonly ?array $accepts,
        public readonly int $minChildren,
        public readonly ?int $maxChildren,
        public readonly ?int $minSpan,
        public readonly ?array $narrowLayout,
        public readonly ?Query $query,
    ) {
        parent::__construct($name, $label, $description, $icon, $version, $file, $partial, $fields, $controls, $lines);
    }

    public function kind(): string
    {
        return self::COMPONENT;
    }

    public function isContainer(): bool
    {
        return $this->accepts !== null;
    }

    public function accepts(string $component): bool
    {
        return $this->accepts !== null && ($this->accepts === ['*'] || in_array($component, $this->accepts, true));
    }

    /** B5.5: its entries field (a component has at most one), or null. */
    public function entriesField(): ?Field
    {
        foreach ($this->fields as $f) {
            if ($f->type === 'entries') {
                return $f;
            }
        }

        return null;
    }

    /** The narrowest column it fits, in grid columns: its own minSpan, else the grid's. */
    public function effectiveMinSpan(int $gridMinSpan): int
    {
        return $this->minSpan ?? $gridMinSpan;
    }

    public function toArray(): array
    {
        return parent::toArray() + [
            'children' => $this->accepts === null ? null : ['accepts' => $this->accepts === ['*'] ? 'all' : $this->accepts, 'min' => $this->minChildren, 'max' => $this->maxChildren],
            'minSpan' => $this->minSpan,
            'narrowLayout' => $this->narrowLayout,
            'query' => $this->query?->toArray(),
        ];
    }
}
