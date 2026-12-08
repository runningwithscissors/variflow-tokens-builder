<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Parts;

/**
 * Something editors fill in. `options` holds the type's own settings (maxLength, rows, toolbar,
 * directories, options, min, max, step, placeholder); see Schema::FIELD_TYPES.
 */
final class Field
{
    /** @param array<string, mixed> $options */
    public function __construct(
        public readonly string $name,
        public readonly string $label,
        public readonly string $type,
        public readonly bool $required,
        public readonly mixed $default,
        public readonly bool $inline,
        public readonly string $instructions,
        public readonly array $options,
        public readonly string $pointer,
        /** B6a: shown only when a sibling select or toggle has one of these values: {field, in} or {field, not}. */
        public readonly ?array $showWhen = null,
    ) {
    }

    /**
     * B6a: is this field shown for these sibling values (the node's own, defaults filled in)? A
     * field with no showWhen always is. Hidden fields keep their values: they're only skipped
     * by the inspector and by `required`.
     *
     * @param array<string, mixed> $values field name => value
     */
    public function shown(array $values, ?Part $part = null): bool
    {
        if ($this->showWhen === null) {
            return true;
        }
        $name = $this->showWhen['field'];
        $v = array_key_exists($name, $values) ? $values[$name] : $part?->field($name)?->default;
        if (isset($this->showWhen['in'])) {
            return in_array($v, $this->showWhen['in'], true);
        }

        return ! in_array($v, $this->showWhen['not'] ?? [], true);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return ['name' => $this->name, 'label' => $this->label, 'type' => $this->type, 'required' => $this->required, 'default' => $this->default, 'inline' => $this->inline] + ($this->options === [] ? [] : ['options' => $this->options]) + ($this->showWhen === null ? [] : ['showWhen' => $this->showWhen]);
    }
}
