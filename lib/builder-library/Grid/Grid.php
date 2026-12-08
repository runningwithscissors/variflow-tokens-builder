<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Grid;

/**
 * S1: the page grid for a site without Variflow Tokens, from the design file (Library\Design).
 * The same model as core's Grid (core/src/Grid/Grid.php) and the same toArray() shape as the
 * Integration API's grid(), so everything that reads TokenSource::grid() works unchanged.
 */
final class Grid
{
    public const COLUMNS = 'grid.columns';
    public const GUTTER = 'grid.gutter';
    public const MIN_SPAN = 'grid.minSpan';
    /** Container name => token. `full` needs no token. */
    public const CONTAINERS = ['default' => 'grid.container.default', 'wide' => 'grid.container.wide'];
    public const BREAKPOINT_GROUP = 'breakpoint';
    public const REQUIRED_BREAKPOINTS = ['sm', 'md', 'lg'];
    /** Where tablet spans start. */
    public const TABLET_FROM = 'sm';
    public const DEFAULT_STACK_BELOW = 'md';
    public const PREFIX = 'vf';

    /**
     * @param array<string, string> $containers  name => value ("1200px")
     * @param array<string, string> $breakpoints name => literal value, narrowest first ("768px")
     * @param list<Preset>          $presets
     */
    public function __construct(
        public readonly int $columns,
        public readonly int $minSpan,
        public readonly string $gutter,
        public readonly array $containers,
        public readonly array $breakpoints,
        public readonly array $presets,
        public readonly bool $presetsDefault,
    ) {
    }

    /** A Grid from TokenSource::grid() (the Integration API's shape, or toArray()'s). @param array<string, mixed> $a */
    public static function fromArray(array $a): self
    {
        $value = fn (mixed $entry): string => (string) (is_array($entry) ? ($entry['value'] ?? '') : $entry);
        $presets = [];
        foreach ((array) ($a['presets'] ?? []) as $p) {
            $presets[] = new Preset((string) $p['name'], (string) $p['label'], array_map('intval', (array) $p['spans']), (string) ($p['stackBelow'] ?? self::DEFAULT_STACK_BELOW), isset($p['tablet']) ? array_map('intval', (array) $p['tablet']) : null, (int) $p['minSlot']);
        }

        return new self(
            (int) $a['columns'],
            (int) $a['minSpan'],
            $value($a['gutter'] ?? ''),
            array_map($value, (array) ($a['containers'] ?? [])),
            array_map($value, (array) ($a['breakpoints'] ?? [])),
            $presets,
            (bool) ($a['presetsDefault'] ?? false),
        );
    }

    /** core's Naming::cssName(): "--{prefix}-{segments joined by '-', lowercased}". */
    public static function cssName(string $token, string $prefix = self::PREFIX): string
    {
        return '--' . $prefix . '-' . strtolower(str_replace('.', '-', $token));
    }

    public function preset(string $name): ?Preset
    {
        foreach ($this->presets as $preset) {
            if ($preset->name === $name) {
                return $preset;
            }
        }

        return null;
    }

    /** The most items any preset lays out. */
    public function maxItems(): int
    {
        return max(1, ...array_map(fn (Preset $p) => count($p->spans), $this->presets));
    }

    /**
     * The variables the layout stylesheet reads, which Tokens' CSS declares when it's installed:
     * the column count, the gutter and the containers. @return array<string, string>
     */
    public function variables(): array
    {
        $out = [self::cssName(self::COLUMNS) => (string) $this->columns, self::cssName(self::GUTTER) => $this->gutter];
        foreach ($this->containers as $name => $value) {
            $out[self::cssName(self::CONTAINERS[$name])] = $value;
        }

        return $out;
    }

    /** The Integration API's grid() shape. @return array<string, mixed> */
    public function toArray(): array
    {
        $entry = fn (string $token, string $value) => ['token' => $token, 'cssName' => self::cssName($token), 'value' => $value];
        $containers = [];
        foreach ($this->containers as $name => $value) {
            $containers[$name] = $entry(self::CONTAINERS[$name], $value);
        }
        $breakpoints = [];
        foreach ($this->breakpoints as $name => $value) {
            $breakpoints[$name] = $entry(self::BREAKPOINT_GROUP . '.' . $name, $value);
        }

        return [
            'columns' => $this->columns,
            'minSpan' => $this->minSpan,
            'gutter' => $entry(self::GUTTER, $this->gutter),
            'containers' => $containers === [] ? new \stdClass() : $containers,
            'breakpoints' => $breakpoints,
            'presetsDefault' => $this->presetsDefault,
            'presets' => array_map(fn (Preset $p) => $p->toArray(), $this->presets),
        ];
    }
}
