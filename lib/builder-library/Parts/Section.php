<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Parts;

use BisonDigital\VariflowBuilder\Library\Json\LineMap;

/** A section shell (*.section.json): the top level of a page. Its content is layouts. */
final class Section extends Part
{
    /**
     * @param list<Field>            $fields
     * @param array<string, Control> $controls
     * @param list<string>|null      $presets the layout presets allowed, null for every preset in the grid
     * @param list<mixed>|null       $tree    the layouts it starts with (content "fixed": the layouts it always has)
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
        public readonly ?array $presets,
        public readonly string $content,
        public readonly ?array $tree,
    ) {
        parent::__construct($name, $label, $description, $icon, $version, $file, $partial, $fields, $controls, $lines);
    }

    public function kind(): string
    {
        return self::SECTION;
    }

    /** The content width when nothing is chosen: the container control's default, else "default". */
    public function width(): string
    {
        return isset($this->controls['container']) ? $this->controls['container']->default : 'default';
    }

    public function toArray(): array
    {
        return parent::toArray() + ['presets' => $this->presets ?? 'all', 'content' => $this->content, 'width' => $this->width(), 'tree' => $this->tree];
    }
}
