<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Edit;

use BisonDigital\VariflowBuilder\Library\Parts\Component;
use BisonDigital\VariflowBuilder\Library\Parts\Control;
use BisonDigital\VariflowBuilder\Library\Parts\Field;
use BisonDigital\VariflowBuilder\Library\Parts\Part;

/** What editors get from a part: its Library entry and its sidebar, as plain data for the edit screen. */
final class PartSummary
{
    /** @return array{kind: string, name: string, label: string, description: string, icon: ?string, version: int, fields: list<array{name: string, label: string, type: string, inline: bool, required: bool}>, appearance: list<array{name: string, summary: string}>, query: bool, container: bool} */
    public static function of(Part $part): array
    {
        return [
            'kind' => $part->kind(),
            'name' => $part->name,
            'label' => $part->label,
            'description' => $part->description,
            'icon' => $part->icon,
            'version' => $part->version,
            'fields' => array_map(fn (Field $f) => ['name' => $f->name, 'label' => $f->label, 'type' => $f->type, 'inline' => $f->inline, 'required' => $f->required], array_values($part->fields)),
            'appearance' => array_map(fn (Control $c) => ['name' => $c->name, 'summary' => $c->summary()], array_values($part->controls)),
            'query' => $part instanceof Component && $part->query !== null,
            'container' => $part instanceof Component && $part->isContainer(),
            // B9: its Library thumbnail's reference, or null.
            'thumbnail' => $part->thumbnail,
        ];
    }
}
