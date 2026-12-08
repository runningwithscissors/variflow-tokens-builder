<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Parts;

use BisonDigital\VariflowBuilder\Library\Json\LineMap;

/**
 * A part a developer wrote: a section shell, a component or a pattern. `file` and `partial` are
 * relative to the site's _sections folder; `lines` maps the schema's JSON pointers to lines.
 */
abstract class Part
{
    public const SECTION = 'section';
    public const COMPONENT = 'component';
    public const PATTERN = 'pattern';

    public const PREVIEW_SWAP = 'swap';
    public const PREVIEW_RELOAD = 'reload';

    /**
     * How the editor's live canvas shows an edit (the schema's "preview"): "swap" re-renders the
     * part's section in place; "reload" reloads the whole page, for markup that page-level CSS or
     * scripts set up once (a slider). Set by the schema reader; patterns don't have one.
     */
    public string $preview = self::PREVIEW_SWAP;

    /**
     * B6a: the image fields whose alt text the partial outputs ({vfb:field:<name>:alt} or
     * {<name>:alt}); set by the Loader from the partial. The publish check asks for alt text only
     * on these: a part with its own alt text field (a text field the partial uses) is left alone.
     *
     * @var list<string>
     */
    public array $altFields = [];

    /**
     * B7: the Library group a component or pattern is listed under ("Media"), or null for "Other".
     * Free text, at most Schema::GROUP_MAX characters; set by the schema reader.
     */
    public ?string $group = null;

    /**
     * B9: the Library thumbnail: a reference to an image file in one of the image field's forms
     * (Thumbnails::FORMS), or null (the Library draws a schematic, or a component's icon). Set by
     * the schema reader.
     */
    public ?string $thumbnail = null;

    /**
     * @param list<Field>            $fields
     * @param array<string, Control> $controls
     */
    public function __construct(
        public readonly string $name,
        public readonly string $label,
        public readonly string $description,
        public readonly ?string $icon,
        public readonly int $version,
        public readonly string $file,
        public readonly ?string $partial,
        public readonly array $fields,
        public readonly array $controls,
        public readonly LineMap $lines,
    ) {
    }

    abstract public function kind(): string;

    public function field(string $name): ?Field
    {
        foreach ($this->fields as $field) {
            if ($field->name === $name) {
                return $field;
            }
        }

        return null;
    }

    public function line(string $pointer): ?int
    {
        return $this->lines->nearest($pointer);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'kind' => $this->kind(),
            'name' => $this->name,
            'label' => $this->label,
            'description' => $this->description,
            'icon' => $this->icon,
            'version' => $this->version,
            'file' => $this->file,
            'partial' => $this->partial,
            'fields' => array_map(fn (Field $f) => $f->toArray(), $this->fields),
            'appearance' => array_values(array_map(fn (Control $c) => $c->toArray(), $this->controls)),
        ] + ($this->preview === self::PREVIEW_RELOAD ? ['preview' => self::PREVIEW_RELOAD] : []) + ($this->group === null ? [] : ['group' => $this->group]) + ($this->thumbnail === null ? [] : ['thumbnail' => $this->thumbnail]);
    }
}
