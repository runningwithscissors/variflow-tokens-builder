<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Design;

use BisonDigital\VariflowBuilder\Library\Grid\DefaultPresets;
use BisonDigital\VariflowBuilder\Library\Grid\Grid;
use BisonDigital\VariflowBuilder\Library\Grid\Preset;
use BisonDigital\VariflowBuilder\Library\Json\LineMap;
use BisonDigital\VariflowBuilder\Library\Motion\Motion;
use BisonDigital\VariflowBuilder\Library\Motion\MotionPreset;
use BisonDigital\VariflowBuilder\Library\Parts\Issue;

/**
 * S1: the design file, `_sections/design.json`, which stands in for Variflow Tokens' build on a
 * site without Tokens (docs/builder.md, "Builder without Tokens"). Pure: read() takes the file's
 * text (null when there's no file, the same as `{}`) and returns the model and its issues. A
 * problem drops only the piece it's in (a bad preset, a scheme, a group), so the rest still
 * works; a file that isn't JSON is one error and the defaults.
 *
 *   grid           columns, minSpan, gutter, containers {default, wide}, breakpoints, presets
 *   schemes        name => label, or {label, description, preview {surface, text, muted, action}}
 *   defaultScheme  a scheme's name
 *   variants       component => {label, default, variants: name => label or {label, description}}
 *   tokens         group => {type, label, values: name => value, or {value, label, description,
 *                  type (when it differs from the group's), preview, deprecated, hidden}}
 *   motion         D1: {entrances, interactions: name => preset, stagger, reducedMotion}, every value
 *                  literal CSS (motion())
 */
final class DesignFile
{
    public const FILE = 'design.json';

    /** Builder's defaults for what the file leaves out. */
    public const COLUMNS = 12;
    public const MIN_SPAN = 3;
    public const GUTTER = '24px';
    public const CONTAINERS = ['default' => '1200px', 'wide' => '1440px'];
    public const BREAKPOINTS = ['sm' => '640px', 'md' => '768px', 'lg' => '1024px'];
    public const MAX_COLUMNS = 24;

    /** The token types a group may have (DTCG's, as Tokens names them). */
    public const TYPES = ['color', 'dimension', 'number', 'duration', 'fontFamily', 'fontWeight', 'shadow', 'string'];

    private const NAME = '/^[a-z0-9][a-zA-Z0-9_-]*$/';
    private const GROUP = '/^[a-z][a-zA-Z0-9_-]*(\.[a-z0-9][a-zA-Z0-9_-]*)*$/';
    private const PRESET_NAME = '#^[A-Za-z0-9_/-]+$#';
    private const LENGTH = '/^(0|\d*\.?\d+(px|rem|em))$/';

    /** @var list<Issue> what parse() finds */
    private array $found = [];
    private LineMap $lines;

    /**
     * @param array<string, array{name: string, label: string, description: ?string, preview: array<string, ?string>}> $schemes
     * @param list<array<string, mixed>> $tokens   the Integration API's tokens() rows
     * @param list<array<string, mixed>> $variants the Integration API's variants() groups
     * @param array<string, string>      $groups   group path => label
     * @param list<Issue>                $issues
     */
    private function __construct(
        public readonly Grid $grid,
        public readonly array $schemes,
        public readonly ?string $defaultScheme,
        public readonly array $tokens,
        public readonly array $variants,
        public readonly array $groups,
        public readonly array $issues,
        public readonly bool $exists,
        public readonly ?Motion $motion = null,
    ) {
    }

    /** The design file's model and issues; null text means there's no file. */
    public static function read(?string $json): self
    {
        $r = new self(self::defaultGrid(), [], null, [], [], [], [], false);

        return $r->parse($json);
    }

    /** A Grid of Builder's defaults (no design file, or no "grid"). */
    public static function defaultGrid(): Grid
    {
        return new Grid(self::COLUMNS, self::MIN_SPAN, self::GUTTER, self::CONTAINERS, self::BREAKPOINTS, DefaultPresets::for(self::COLUMNS, self::MIN_SPAN), true);
    }

    public function hasErrors(): bool
    {
        foreach ($this->issues as $issue) {
            if ($issue->isError()) {
                return true;
            }
        }

        return false;
    }

    // -- reading ---------------------------------------------------------------------------------

    private function parse(?string $json): self
    {
        if ($json === null) {
            return $this;
        }
        $this->lines = LineMap::build($json);
        try {
            $data = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            return $this->with([Issue::error('design_json', sprintf('design.json isn\'t valid JSON (%s), so Builder uses its defaults: a 12-column grid and no schemes, variants or tokens.', $e->getMessage()), self::FILE, LineMap::errorLine($json) ?? 1)], exists: true);
        }
        if (! is_array($data) || ($data !== [] && array_is_list($data))) {
            return $this->with([Issue::error('design_json', 'design.json must be an object: { "grid": …, "schemes": …, "variants": …, "tokens": … }. Builder uses its defaults.', self::FILE, 1)], exists: true);
        }
        foreach (array_keys($data) as $key) {
            if (! in_array($key, ['$schema', '$comment', 'grid', 'schemes', 'defaultScheme', 'variants', 'tokens', 'motion'], true)) {
                $this->warn('design_unknown_key', sprintf('design.json has "%s", which Builder doesn\'t read (it reads grid, schemes, defaultScheme, variants, tokens and motion). It\'s ignored.', $key), '/' . LineMap::escape((string) $key));
            }
        }
        $grid = $this->grid($data['grid'] ?? null, array_key_exists('grid', $data));
        $schemes = $this->schemes($data['schemes'] ?? null, array_key_exists('schemes', $data));
        $default = null;
        if (array_key_exists('defaultScheme', $data)) {
            if (is_string($data['defaultScheme']) && isset($schemes[$data['defaultScheme']])) {
                $default = $data['defaultScheme'];
            } else {
                $this->error('design_default_scheme', sprintf('defaultScheme must name one of the schemes (%s).', $schemes === [] ? 'there are none' : implode(', ', array_keys($schemes))), '/defaultScheme');
            }
        }
        [$tokens, $groups] = $this->tokens($data['tokens'] ?? null, array_key_exists('tokens', $data));
        $variants = $this->variants($data['variants'] ?? null, array_key_exists('variants', $data));
        $motion = array_key_exists('motion', $data) ? $this->motion($data['motion']) : null;

        return new self($grid, $schemes, $default, $tokens, $variants, $groups, $this->found, true, $motion);
    }

    /** @param list<Issue> $issues */
    private function with(array $issues, bool $exists): self
    {
        return new self($this->grid, [], null, [], [], [], $issues, $exists);
    }

    private function error(string $code, string $message, string $pointer): void
    {
        $this->found[] = Issue::error($code, $message, self::FILE, $this->lines->nearest($pointer), $pointer);
    }

    private function warn(string $code, string $message, string $pointer): void
    {
        $this->found[] = Issue::warning($code, $message, self::FILE, $this->lines->nearest($pointer), $pointer);
    }

    private static function isObject(mixed $v): bool
    {
        return is_array($v) && ($v === [] || ! array_is_list($v));
    }

    // -- grid ------------------------------------------------------------------------------------

    private function grid(mixed $raw, bool $given): Grid
    {
        if (! $given) {
            return self::defaultGrid();
        }
        if (! self::isObject($raw)) {
            $this->error('design_grid', 'grid must be an object: { "columns": 12, "minSpan": 3, "gutter": "24px", … }. Builder uses its default grid.', '/grid');

            return self::defaultGrid();
        }
        $columns = $this->whole($raw, 'columns', self::COLUMNS, 1, self::MAX_COLUMNS);
        $minSpan = $this->whole($raw, 'minSpan', min(self::MIN_SPAN, $columns), 1, $columns);
        $gutter = self::GUTTER;
        if (array_key_exists('gutter', $raw)) {
            if (is_string($raw['gutter']) && trim($raw['gutter']) !== '' && ! preg_match('/[;{}<>]/', $raw['gutter'])) {
                $gutter = trim($raw['gutter']);
            } else {
                $this->error('design_grid', sprintf('grid.gutter must be a CSS length, such as "24px" or "1.5rem". Using %s.', self::GUTTER), '/grid/gutter');
            }
        }
        $containers = self::CONTAINERS;
        if (array_key_exists('containers', $raw)) {
            $containers = [];
            if (! self::isObject($raw['containers'])) {
                $this->error('design_grid', 'grid.containers must be an object: { "default": "1200px", "wide": "1440px" }.', '/grid/containers');
            } else {
                foreach ($raw['containers'] as $name => $value) {
                    $at = '/grid/containers/' . LineMap::escape((string) $name);
                    if (! isset(Grid::CONTAINERS[$name])) {
                        $this->warn('design_grid', sprintf('grid.containers has "%s"; the containers are default and wide (full needs none). It\'s ignored.', $name), $at);
                    } elseif (! is_string($value) || trim($value) === '' || preg_match('/[;{}<>]/', $value)) {
                        $this->error('design_grid', sprintf('grid.containers.%s must be a CSS length, such as "1200px".', $name), $at);
                    } else {
                        $containers[(string) $name] = trim($value);
                    }
                }
            }
        }
        $breakpoints = self::BREAKPOINTS;
        if (array_key_exists('breakpoints', $raw)) {
            $breakpoints = $this->breakpoints($raw['breakpoints']);
        }
        $px = array_map(fn (string $v) => self::px($v), $breakpoints);
        if (! array_key_exists('presets', $raw)) {
            return new Grid($columns, $minSpan, $gutter, $containers, $breakpoints, DefaultPresets::for($columns, $minSpan), true);
        }
        $presets = $this->presets($raw['presets'], $columns, $minSpan, $px);
        if ($presets === []) {
            $this->error('design_grid', 'grid.presets has no usable presets, so Builder offers its defaults.', '/grid/presets');

            return new Grid($columns, $minSpan, $gutter, $containers, $breakpoints, DefaultPresets::for($columns, $minSpan), true);
        }

        return new Grid($columns, $minSpan, $gutter, $containers, $breakpoints, $presets, false);
    }

    /** @param array<string, mixed> $raw */
    private function whole(array $raw, string $key, int $default, int $min, int $max): int
    {
        if (! array_key_exists($key, $raw)) {
            return $default;
        }
        $v = $raw[$key];
        if (is_int($v) && $v >= $min && $v <= $max) {
            return $v;
        }
        $this->error('design_grid', sprintf('grid.%s must be a whole number from %d to %d. Using %d.', $key, $min, $max, $default), '/grid/' . $key);

        return $default;
    }

    /** @return array<string, string> name => literal, narrowest first */
    private function breakpoints(mixed $raw): array
    {
        if (! self::isObject($raw)) {
            $this->error('design_grid', 'grid.breakpoints must be an object: { "sm": "640px", "md": "768px", "lg": "1024px" }. Using the defaults.', '/grid/breakpoints');

            return self::BREAKPOINTS;
        }
        $out = [];
        foreach ($raw as $name => $value) {
            $name = (string) $name;
            $at = '/grid/breakpoints/' . LineMap::escape((string) $name);
            if (! is_string($name) || preg_match(self::NAME, $name) !== 1) {
                $this->error('design_grid', sprintf('Breakpoint "%s" needs a name of lowercase letters and digits.', $name), $at);
            } elseif (! is_string($value) || preg_match(self::LENGTH, trim($value)) !== 1) {
                $this->error('design_grid', sprintf('Breakpoint %s must be a length in px, rem or em, such as "768px" (media queries can\'t read variables).', $name), $at);
            } else {
                $out[$name] = trim($value);
            }
        }
        foreach (Grid::REQUIRED_BREAKPOINTS as $need) {
            if (! isset($out[$need])) {
                $this->error('design_grid', sprintf('grid.breakpoints needs %s (it needs sm, md and lg). Using the default breakpoints.', $need), '/grid/breakpoints');

                return self::BREAKPOINTS;
            }
        }
        uasort($out, fn (string $a, string $b) => self::px($a) <=> self::px($b));

        return $out;
    }

    private static function px(string $length): float
    {
        $n = (float) $length;

        return str_ends_with($length, 'px') ? $n : $n * 16;
    }

    /**
     * Presets as Tokens reads them from a token file (core's GridReader::presets()), with its
     * rules and messages.
     *
     * @param array<string, float> $breakpoints name => px
     * @return list<Preset>
     */
    private function presets(mixed $raw, int $columns, int $minSpan, array $breakpoints): array
    {
        if (! is_array($raw) || ! array_is_list($raw)) {
            $this->error('preset_invalid', 'presets must be a list of presets: { "name": "8/4", "label": "8 / 4", "spans": [8, 4] }.', '/grid/presets');

            return [];
        }
        $out = [];
        $names = [];
        foreach ($raw as $i => $p) {
            $at = '/grid/presets/' . $i;
            $n = $i + 1;
            if (! self::isObject($p) || $p === []) {
                $this->error('preset_invalid', sprintf('Preset %d must be an object with a name, a label and spans.', $n), $at);
                continue;
            }
            $name = $p['name'] ?? null;
            if (! is_string($name) || preg_match(self::PRESET_NAME, $name) !== 1) {
                $this->error('preset_invalid', sprintf('Preset %d needs a "name" of letters, digits, "-", "_" and "/", such as "8/4" or "3-across".', $n), $at . (array_key_exists('name', $p) ? '/name' : ''));
                continue;
            }
            $label = $p['label'] ?? $name;
            if (! is_string($label) || trim($label) === '') {
                $this->error('preset_invalid', sprintf('Preset "%s" has a "label" that isn\'t text.', $name), $at . '/label');
                continue;
            }
            if (isset($names[$name])) {
                $this->error('preset_name_duplicate', sprintf('Two presets are named "%s" (presets %d and %d). Names must be unique.', $name, $names[$name], $n), $at . '/name');
                continue;
            }
            $names[$name] = $n;
            $spans = self::spanList($p['spans'] ?? null);
            if ($spans === null) {
                $this->error('preset_invalid', sprintf('Preset "%s" needs "spans": a list of whole numbers of columns, such as [8, 4].', $name), $at . (array_key_exists('spans', $p) ? '/spans' : ''));
                continue;
            }
            $bad = false;
            if (array_sum($spans) !== $columns) {
                $this->error('preset_spans_sum', sprintf('Preset "%s" spans add up to %d; they must add up to grid.columns (%d).', $name, array_sum($spans), $columns), $at . '/spans');
                $bad = true;
            }
            if (min($spans) < $minSpan) {
                $this->error('preset_span_narrow', sprintf('Preset "%s" has a span of %d, narrower than grid.minSpan (%d).', $name, min($spans), $minSpan), $at . '/spans');
                $bad = true;
            }
            $stackBelow = $p['stackBelow'] ?? Grid::DEFAULT_STACK_BELOW;
            if (! is_string($stackBelow) || ! isset($breakpoints[$stackBelow])) {
                $this->error('preset_breakpoint_unknown', sprintf('Preset "%s" stacks below "%s", which isn\'t a breakpoint. Use %s.', $name, is_scalar($stackBelow) ? (string) $stackBelow : gettype($stackBelow), implode(', ', array_keys($breakpoints))), $at . (array_key_exists('stackBelow', $p) ? '/stackBelow' : ''));
                $bad = true;
            }
            $tablet = null;
            if (! $bad && array_key_exists('tablet', $p) && $p['tablet'] !== null) {
                $tablet = self::spanList($p['tablet']);
                $problem = match (true) {
                    $tablet === null => 'must be a list of whole numbers of columns',
                    count($tablet) !== count($spans) => sprintf('has %d spans for %d items', count($tablet), count($spans)),
                    max($tablet) > $columns => sprintf('has a span wider than grid.columns (%d)', $columns),
                    min($tablet) < $minSpan => sprintf('has a span of %d, narrower than grid.minSpan (%d)', min($tablet), $minSpan),
                    ! self::fillsRows($tablet, $columns) => sprintf('must fill whole rows of %d columns (wrapping is fine: [6, 6, 12])', $columns),
                    default => null,
                };
                if ($problem !== null) {
                    $this->error('preset_tablet_invalid', sprintf('Preset "%s" tablet %s.', $name, $problem), $at . '/tablet');
                    continue;
                }
                if ($breakpoints[$stackBelow] <= ($breakpoints[Grid::TABLET_FROM] ?? 0.0)) {
                    $this->warn('preset_tablet_unused', sprintf('Preset "%s" stacks below "%s", so its tablet spans (used from sm until it stops stacking) never apply.', $name, $stackBelow), $at . '/tablet');
                    $tablet = null;
                }
            }
            if ($bad) {
                continue;
            }
            $out[] = new Preset($name, trim($label), $spans, $stackBelow, $tablet, Preset::minSlot($spans, $columns, $minSpan));
        }

        return $out;
    }

    /** @return list<int>|null */
    private static function spanList(mixed $raw): ?array
    {
        if (! is_array($raw) || $raw === [] || ! array_is_list($raw)) {
            return null;
        }
        $out = [];
        foreach ($raw as $span) {
            if (! is_int($span) || $span < 1) {
                return null;
            }
            $out[] = $span;
        }

        return $out;
    }

    /** @param list<int> $spans */
    private static function fillsRows(array $spans, int $columns): bool
    {
        $row = 0;
        foreach ($spans as $span) {
            if ($row + $span > $columns) {
                return false;
            }
            $row = ($row + $span) % $columns;
        }

        return $row === 0;
    }

    // -- schemes ---------------------------------------------------------------------------------

    /** @return array<string, array{name: string, label: string, description: ?string, preview: array<string, ?string>}> */
    private function schemes(mixed $raw, bool $given): array
    {
        if (! $given) {
            return [];
        }
        if (! self::isObject($raw)) {
            $this->error('design_schemes', 'schemes must be an object: { "light": "Light", "dark": { "label": "Dark" } }.', '/schemes');

            return [];
        }
        $out = [];
        foreach ($raw as $name => $s) {
            $name = (string) $name;
            $at = '/schemes/' . LineMap::escape((string) $name);
            if (! is_string($name) || preg_match('/^[a-z][a-z0-9-]*$/', $name) !== 1) {
                $this->error('design_schemes', sprintf('Scheme "%s" needs a name of lowercase letters, digits and "-", starting with a letter (it\'s the data-vf-scheme value).', $name), $at);
                continue;
            }
            $meta = $this->meta($s, $at, 'Scheme "' . $name . '"');
            if ($meta === null) {
                continue;
            }
            $preview = [];
            foreach (['surface', 'text', 'muted', 'action'] as $role) {
                $preview[$role] = $this->colour($meta['raw']['preview'][$role] ?? null, $at . '/preview/' . $role);
            }
            $out[$name] = ['name' => $name, 'label' => $meta['label'] ?? self::label($name), 'description' => $meta['description'], 'preview' => $preview];
        }

        return $out;
    }

    /**
     * A label string, or an object with label and description.
     *
     * @return array{label: ?string, description: ?string, raw: array<string, mixed>}|null
     */
    private function meta(mixed $v, string $at, string $what): ?array
    {
        if (is_string($v)) {
            return ['label' => trim($v) === '' ? null : trim($v), 'description' => null, 'raw' => []];
        }
        if (! self::isObject($v)) {
            $this->error('design_entry', sprintf('%s must be a label ("Dark") or an object ({ "label": "Dark" }).', $what), $at);

            return null;
        }
        $label = $v['label'] ?? null;
        $description = $v['description'] ?? null;

        return [
            'label' => is_string($label) && trim($label) !== '' ? trim($label) : null,
            'description' => is_string($description) && trim($description) !== '' ? trim($description) : null,
            'raw' => $v,
        ];
    }

    /** A preview colour: any CSS colour a picker can draw (not a var(), which the CP can't resolve). */
    private function colour(mixed $v, string $at): ?string
    {
        if ($v === null) {
            return null;
        }
        if (is_string($v) && preg_match('/^(#[0-9a-fA-F]{3,8}|(rgb|rgba|hsl|hsla|oklch|oklab|lab|lch|color)\([^;{}<>()]*\)|[a-z]+)$/', trim($v)) === 1) {
            return trim($v);
        }
        $this->warn('design_preview', 'A preview is a literal colour the control panel can draw ("#2f6f4f", "rgb(…)", "oklch(…)"), not a variable. It\'s left out.', $at);

        return null;
    }

    /** core's Naming::label(): the last two segments, "color.action.primary" → "Action primary". */
    public static function label(string $path): string
    {
        $words = implode(' ', array_slice(explode('.', $path), -2));

        return ucfirst(strtolower(trim((string) preg_replace('/[\s_-]+/', ' ', $words))));
    }

    // -- tokens ----------------------------------------------------------------------------------

    /** @return array{0: list<array<string, mixed>>, 1: array<string, string>} */
    private function tokens(mixed $raw, bool $given): array
    {
        if (! $given) {
            return [[], []];
        }
        if (! self::isObject($raw)) {
            $this->error('design_tokens', 'tokens must be an object of groups: { "space": { "type": "dimension", "values": { "md": "1rem" } } }.', '/tokens');

            return [[], []];
        }
        $out = [];
        $groups = [];
        $paths = [];
        foreach ($raw as $group => $g) {
            $at = '/tokens/' . LineMap::escape((string) $group);
            if (! is_string($group) || preg_match(self::GROUP, $group) !== 1) {
                $this->error('design_tokens', sprintf('Token group "%s" needs a name like "space" or "color.accent" (lowercase first letters, dots between levels).', $group), $at);
                continue;
            }
            if (! self::isObject($g)) {
                $this->error('design_tokens', sprintf('Token group %s must be an object: { "type": "dimension", "values": { … } }.', $group), $at);
                continue;
            }
            $type = $g['type'] ?? null;
            if (! is_string($type) || ! in_array($type, self::TYPES, true)) {
                $this->error('design_tokens', sprintf('Token group %s needs a "type": %s.', $group, implode(', ', self::TYPES)), $at . (array_key_exists('type', $g) ? '/type' : ''));
                continue;
            }
            if (! self::isObject($g['values'] ?? null) || $g['values'] === []) {
                $this->error('design_tokens', sprintf('Token group %s needs "values": { "name": "value", … }.', $group), $at . (array_key_exists('values', $g) ? '/values' : ''));
                continue;
            }
            $groups[$group] = is_string($g['label'] ?? null) && trim($g['label']) !== '' ? trim($g['label']) : self::label($group);
            foreach ($g['values'] as $name => $v) {
                $name = (string) $name;   // json_decode makes "100" an int key
                $vat = $at . '/values/' . LineMap::escape((string) $name);
                $path = $group . '.' . $name;
                if (! is_string($name) || preg_match(self::NAME, $name) !== 1) {
                    $this->error('design_tokens', sprintf('Token "%s" in %s needs a name of letters, digits, "-" and "_", such as "md" or "3xl".', $name, $group), $vat);
                    continue;
                }
                if (isset($paths[$path])) {
                    $this->error('design_tokens', sprintf('Two tokens are %s. Each name must be unique.', $path), $vat);
                    continue;
                }
                $value = is_array($v) ? ($v['value'] ?? null) : $v;
                if (is_int($value) || is_float($value)) {
                    $value = (string) $value;
                }
                if (! is_string($value) || trim($value) === '' || preg_match('/[;{}<>]/', $value) === 1) {
                    $this->error('design_tokens', sprintf('Token %s needs a CSS value ("2rem", "#2f6f4f", "var(--brand)"), without ";", braces or angle brackets.', $path), $vat);
                    continue;
                }
                if (is_array($v) && ! self::isObject($v)) {
                    $this->error('design_tokens', sprintf('Token %s must be a value or an object: { "value": "2rem", "label": "Large" }.', $path), $vat);
                    continue;
                }
                $o = is_array($v) ? $v : [];
                $ttype = $o['type'] ?? $type;
                if (! is_string($ttype) || ! in_array($ttype, self::TYPES, true)) {
                    $this->error('design_tokens', sprintf('Token %s has a "type" Builder doesn\'t know: use %s.', $path, implode(', ', self::TYPES)), $vat . '/type');
                    continue;
                }
                $paths[$path] = true;
                $row = [
                    'path' => $path,
                    'type' => $ttype,
                    'label' => is_string($o['label'] ?? null) && trim($o['label']) !== '' ? trim($o['label']) : self::label($path),
                    'tier' => 'design',
                    'value' => trim($value),
                    'deprecated' => ($o['deprecated'] ?? false) === true,
                    'description' => is_string($o['description'] ?? null) ? $o['description'] : null,
                ];
                if (($o['hidden'] ?? false) === true) {
                    $row['hidden'] = true;
                }
                if ($ttype === 'color') {
                    $row['preview'] = array_key_exists('preview', $o) ? $this->colour($o['preview'], $vat . '/preview') : $this->colourOf(trim($value));
                } elseif (array_key_exists('preview', $o)) {
                    $row['preview'] = is_string($o['preview']) ? $o['preview'] : null;
                }
                $out[] = $row;
            }
        }

        return [$out, $groups];
    }

    /** A colour token's value when the control panel can draw it as written, else null. */
    private function colourOf(string $value): ?string
    {
        return preg_match('/^(#[0-9a-fA-F]{3,8}|(rgb|rgba|hsl|hsla|oklch|oklab|lab|lch|color)\([^;{}<>()]*\)|[a-z]+)$/', $value) === 1 ? $value : null;
    }

    // -- motion (D1) -------------------------------------------------------------------------------

    private const TIME = '/^\d*\.?\d+(ms|s)$/';
    private const EASING = '/^(linear|ease|ease-in|ease-out|ease-in-out|step-start|step-end|(cubic-bezier|linear|steps)\([^;{}<>()]*\))$/';
    private const ENTRANCE_KEYS = ['label', 'description', 'duration', 'easing', 'delay', 'fade', 'from', 'distance', 'scale'];
    private const INTERACTION_KEYS = ['label', 'description', 'duration', 'easing', 'hover', 'press'];
    private const STATE_KEYS = ['move', 'scale', 'shadow', 'background', 'color'];

    /**
     * Motion presets with literal values: the same model as a token file's (MotionPreset), where
     * each "token" a preset names is the CSS value itself, so MotionCompiler writes it as it is
     * (DesignTokens::motionCss()). Null when there's no usable motion.
     */
    private function motion(mixed $raw): ?Motion
    {
        if (! self::isObject($raw)) {
            $this->error('design_motion', 'motion must be an object: { "entrances": { … }, "interactions": { … }, "stagger": "80ms" }.', '/motion');

            return null;
        }
        foreach (array_keys($raw) as $key) {
            if (! in_array($key, ['entrances', 'interactions', 'stagger', 'reducedMotion'], true)) {
                $this->warn('design_unknown_key', sprintf('motion has "%s", which Builder doesn\'t read (it reads entrances, interactions, stagger and reducedMotion). It\'s ignored.', $key), '/motion/' . LineMap::escape((string) $key));
            }
        }
        $names = [];
        $entrances = [];
        foreach ($this->presetList($raw['entrances'] ?? null, 'entrances') as [$name, $p, $at]) {
            $preset = $this->entrance($name, $p, $at, $names);
            if ($preset !== null) {
                $entrances[] = $preset;
            }
        }
        $interactions = [];
        foreach ($this->presetList($raw['interactions'] ?? null, 'interactions') as [$name, $p, $at]) {
            $preset = $this->interaction($name, $p, $at, $names);
            if ($preset !== null) {
                $interactions[] = $preset;
            }
        }
        $stagger = null;
        if (array_key_exists('stagger', $raw)) {
            if (is_string($raw['stagger']) && preg_match(self::TIME, trim($raw['stagger'])) === 1) {
                $stagger = trim($raw['stagger']);
            } else {
                $this->error('design_motion', sprintf('motion.stagger is the delay between staggered items, such as "80ms". Using %s.', Motion::DEFAULT_STAGGER), '/motion/stagger');
            }
        }
        $mode = Motion::SOFTEN;
        if (array_key_exists('reducedMotion', $raw)) {
            if (in_array($raw['reducedMotion'], Motion::MODES, true)) {
                $mode = (string) $raw['reducedMotion'];
            } else {
                $this->error('design_motion', 'motion.reducedMotion is "soften" (fades only, the default), "off" (nothing moves) or "none" (your CSS decides).', '/motion/reducedMotion');
            }
        }
        if ($entrances === [] && $interactions === []) {
            return null;
        }

        return new Motion($entrances, $interactions, $stagger, $mode, [], $stagger ?? Motion::DEFAULT_STAGGER);
    }

    /** @return list<array{0: string, 1: array<string, mixed>, 2: string}> name, preset, pointer */
    private function presetList(mixed $raw, string $key): array
    {
        if ($raw === null) {
            return [];
        }
        if (! self::isObject($raw)) {
            $this->error('design_motion', sprintf('motion.%s is an object of presets: { "rise": { … } }.', $key), '/motion/' . $key);

            return [];
        }
        $out = [];
        foreach ($raw as $name => $p) {
            $name = (string) $name;
            $at = '/motion/' . $key . '/' . LineMap::escape($name);
            if (preg_match('/^[a-z][a-z0-9-]*$/', $name) !== 1) {
                $this->error('design_motion', sprintf('Motion preset "%s" needs a name of lowercase letters, digits and "-" (it\'s the data-vf-enter or data-vf-interact value).', $name), $at);
                continue;
            }
            if (! self::isObject($p)) {
                $this->error('design_motion', sprintf('Motion preset %s must be an object: { "duration": "400ms", … }.', $name), $at);
                continue;
            }
            $out[] = [$name, $p, $at];
        }

        return $out;
    }

    /**
     * Label, description, duration and easing, shared by both kinds; null after an error.
     *
     * @param array<string, mixed> $p
     * @param list<string>         $keys
     * @param array<string, true>  $names
     * @return array{0: string, 1: ?string, 2: string, 3: string}|null
     */
    private function head(string $name, array $p, string $at, array $keys, array &$names): ?array
    {
        foreach (array_keys($p) as $key) {
            if (! in_array($key, $keys, true)) {
                $this->warn('design_unknown_key', sprintf('Motion preset %s has "%s", which isn\'t one of %s. It\'s ignored.', $name, $key, implode(', ', $keys)), $at . '/' . LineMap::escape((string) $key));
            }
        }
        if (isset($names[$name])) {
            $this->error('design_motion', sprintf('Two motion presets are named "%s". Names must be unique across entrances and interactions.', $name), $at);

            return null;
        }
        $names[$name] = true;
        $duration = is_string($p['duration'] ?? null) ? trim($p['duration']) : '';
        if (preg_match(self::TIME, $duration) !== 1) {
            $this->error('design_motion', sprintf('Motion preset %s needs a "duration", such as "400ms" or "0.4s".', $name), $at . (array_key_exists('duration', $p) ? '/duration' : ''));

            return null;
        }
        $easing = 'ease-out';
        if (array_key_exists('easing', $p)) {
            $easing = is_string($p['easing']) ? trim($p['easing']) : '';
            if (preg_match(self::EASING, $easing) !== 1) {
                $this->error('design_motion', sprintf('Motion preset %s has an easing CSS can\'t use: a keyword (ease-out, ease-in-out, linear…) or cubic-bezier(…), linear(…) or steps(…).', $name), $at . '/easing');

                return null;
            }
        }
        $label = is_string($p['label'] ?? null) && trim($p['label']) !== '' ? trim($p['label']) : self::label($name);
        $description = is_string($p['description'] ?? null) && trim($p['description']) !== '' ? trim($p['description']) : null;

        return [$label, $description, $duration, $easing];
    }

    /** A CSS length for a move: "16px", "1rem", "-3px"; null when it isn't one. */
    private static function length(mixed $v): ?string
    {
        return is_string($v) && preg_match('/^-?(0|\d*\.?\d+(px|rem|em|%|vh|vw))$/', trim($v)) === 1 ? trim($v) : null;
    }

    /** @param array<string, mixed> $p @param array<string, true> $names */
    private function entrance(string $name, array $p, string $at, array &$names): ?MotionPreset
    {
        $head = $this->head($name, $p, $at, self::ENTRANCE_KEYS, $names);
        if ($head === null) {
            return null;
        }
        [$label, $description, $duration, $easing] = $head;
        $delay = null;
        if (array_key_exists('delay', $p)) {
            $delay = is_string($p['delay']) ? trim($p['delay']) : '';
            if (preg_match(self::TIME, $delay) !== 1) {
                $this->error('design_motion', sprintf('Entrance %s has a "delay" that isn\'t a time, such as "100ms".', $name), $at . '/delay');

                return null;
            }
        }
        $fade = ($p['fade'] ?? false) === true;
        $from = null;
        $distance = null;
        if (array_key_exists('from', $p)) {
            if (! is_string($p['from']) || ! isset(MotionPreset::FROM[$p['from']])) {
                $this->error('design_motion', sprintf('Entrance %s comes "from" below, above, start or end.', $name), $at . '/from');

                return null;
            }
            $from = $p['from'];
            $distance = self::length($p['distance'] ?? null);
            if ($distance === null) {
                $this->error('design_motion', sprintf('Entrance %s moves from %s: give it a "distance", such as "24px".', $name, $from), $at . (array_key_exists('distance', $p) ? '/distance' : ''));

                return null;
            }
        }
        $scale = null;
        if (array_key_exists('scale', $p)) {
            if (! is_int($p['scale']) && ! is_float($p['scale']) || $p['scale'] <= 0 || $p['scale'] > 3) {
                $this->error('design_motion', sprintf('Entrance %s has a "scale" that isn\'t a number such as 0.95.', $name), $at . '/scale');

                return null;
            }
            $scale = (float) $p['scale'];
        }
        if (! $fade && $from === null && $scale === null) {
            $this->error('design_motion', sprintf('Entrance %s doesn\'t do anything: give it "fade": true, a "from" and "distance", or a "scale".', $name), $at);

            return null;
        }
        $sign = $from === null ? null : MotionPreset::FROM[$from];
        $part = fn (int $s): string => match ($s) {
            0 => '0',
            1 => (string) $distance,
            default => str_starts_with((string) $distance, '-') ? substr((string) $distance, 1) : '-' . $distance,
        };
        $preview = [
            'duration' => $duration,
            'delay' => $delay ?? '0ms',
            'easing' => $easing,
            'opacity' => $fade ? '0' : null,
            'translate' => $sign === null ? null : $part($sign[0]) . ' ' . $part($sign[1]),
            'scale' => $scale === null ? null : rtrim(rtrim(sprintf('%.6F', $scale), '0'), '.'),
        ];

        return new MotionPreset(MotionPreset::ENTRANCE, $name, $label, $description, $duration, $easing, $delay, null, $fade, $from, $distance, $scale, [], $preview);
    }

    /** @param array<string, mixed> $p @param array<string, true> $names */
    private function interaction(string $name, array $p, string $at, array &$names): ?MotionPreset
    {
        $head = $this->head($name, $p, $at, self::INTERACTION_KEYS, $names);
        if ($head === null) {
            return null;
        }
        [$label, $description, $duration, $easing] = $head;
        $states = [];
        $preview = ['duration' => $duration, 'delay' => '0ms', 'easing' => $easing];
        foreach (MotionPreset::STATES as $stateName) {
            if (! array_key_exists($stateName, $p)) {
                continue;
            }
            $sat = $at . '/' . $stateName;
            $raw = $p[$stateName];
            if (! self::isObject($raw)) {
                $this->error('design_motion', sprintf('Interaction %s\'s "%s" is an object: { "move": "-3px", "scale": 1.02, "shadow": "…" }.', $name, $stateName), $sat);

                return null;
            }
            foreach (array_keys($raw) as $key) {
                if (! in_array($key, self::STATE_KEYS, true)) {
                    $this->warn('design_unknown_key', sprintf('Interaction %s\'s %s has "%s", which isn\'t one of %s. It\'s ignored.', $name, $stateName, $key, implode(', ', self::STATE_KEYS)), $sat . '/' . LineMap::escape((string) $key));
                }
            }
            $state = ['move' => null, 'scale' => null, 'shadow' => null, 'background' => null, 'color' => null];
            $out = [];
            if (array_key_exists('move', $raw)) {
                $parts = is_string($raw['move']) ? preg_split('/\s+/', trim($raw['move'])) : [];
                $lengths = array_map(fn ($v) => self::length($v), $parts);
                if ($parts === [] || count($parts) > 2 || in_array(null, $lengths, true)) {
                    $this->error('design_motion', sprintf('Interaction %s\'s %s "move" is a length up (negative) or down, such as "-3px", or "x y", such as "0 -3px".', $name, $stateName), $sat . '/move');

                    return null;
                }
                [$x, $y] = count($lengths) === 2 ? $lengths : ['0', $lengths[0]];
                $axis = fn (string $v): ?array => $v === '0' ? null : ['token' => $v, 'negate' => false];
                $state['move'] = ['x' => $axis($x), 'y' => $axis($y)];
                $out['translate'] = $x . ' ' . $y;
            }
            if (array_key_exists('scale', $raw)) {
                if (! is_int($raw['scale']) && ! is_float($raw['scale']) || $raw['scale'] <= 0 || $raw['scale'] > 3) {
                    $this->error('design_motion', sprintf('Interaction %s\'s %s "scale" is a number such as 1.02.', $name, $stateName), $sat . '/scale');

                    return null;
                }
                $state['scale'] = (float) $raw['scale'];
                $out['scale'] = rtrim(rtrim(sprintf('%.6F', $state['scale']), '0'), '.');
            }
            foreach (['shadow' => 'box-shadow', 'background' => 'background-color', 'color' => 'color'] as $key => $property) {
                if (! array_key_exists($key, $raw)) {
                    continue;
                }
                if (! is_string($raw[$key]) || trim($raw[$key]) === '' || preg_match('/[;{}<>]/', $raw[$key]) === 1) {
                    $this->error('design_motion', sprintf('Interaction %s\'s %s "%s" is a CSS value, without ";", braces or angle brackets.', $name, $stateName, $key), $sat . '/' . $key);

                    return null;
                }
                $state[$key] = trim($raw[$key]);
                $out[$property] = trim($raw[$key]);
            }
            if ($out === []) {
                continue;
            }
            $states[$stateName] = $state;
            $preview[$stateName] = $out;
        }
        if ($states === []) {
            $this->error('design_motion', sprintf('Interaction %s doesn\'t do anything: give it a "hover" (also used for keyboard focus) or "press" that moves, scales, or changes the shadow, background or color.', $name), $at);

            return null;
        }

        return new MotionPreset(MotionPreset::INTERACTION, $name, $label, $description, $duration, $easing, null, null, false, null, null, null, $states, $preview);
    }

    // -- variants --------------------------------------------------------------------------------

    /** @return list<array<string, mixed>> */
    private function variants(mixed $raw, bool $given): array
    {
        if (! $given) {
            return [];
        }
        if (! self::isObject($raw)) {
            $this->error('design_variants', 'variants must be an object of components: { "button": { "default": "primary", "variants": { "primary": "Primary", "outline": "Outline" } } }.', '/variants');

            return [];
        }
        $out = [];
        foreach ($raw as $component => $g) {
            $at = '/variants/' . LineMap::escape((string) $component);
            $key = is_string($component) && str_starts_with($component, 'component.') ? substr($component, 10) : $component;
            if (! is_string($key) || preg_match('/^[a-z][a-z0-9-]*$/', $key) !== 1) {
                $this->error('design_variants', sprintf('Component "%s" needs a name of lowercase letters, digits and "-", such as "button" (variants are referenced as button:outline).', $component), $at);
                continue;
            }
            if (! self::isObject($g) || ! self::isObject($g['variants'] ?? null) || $g['variants'] === []) {
                $this->error('design_variants', sprintf('%s needs "variants": { "primary": "Primary", … }.', $key), $at);
                continue;
            }
            $variants = [];
            foreach ($g['variants'] as $name => $v) {
                $name = (string) $name;
                $vat = $at . '/variants/' . LineMap::escape((string) $name);
                if (! is_string($name) || preg_match('/^[a-z][a-z0-9-]*$/', $name) !== 1) {
                    $this->error('design_variants', sprintf('Variant "%s" of %s needs a name of lowercase letters, digits and "-".', $name, $key), $vat);
                    continue;
                }
                $meta = $this->meta($v, $vat, sprintf('Variant %s:%s', $key, $name));
                if ($meta === null) {
                    continue;
                }
                $variants[$name] = ['name' => $name, 'ref' => $key . ':' . $name, 'label' => $meta['label'] ?? self::label($name), 'description' => $meta['description']];
            }
            if ($variants === []) {
                continue;
            }
            $default = $g['default'] ?? array_key_first($variants);
            if (! is_string($default) || ! isset($variants[$default])) {
                $this->error('design_variants', sprintf('%s\'s default "%s" isn\'t one of its variants (%s). Using %s.', $key, is_scalar($default) ? (string) $default : gettype($default), implode(', ', array_keys($variants)), array_key_first($variants)), $at . '/default');
                $default = (string) array_key_first($variants);
            }
            $list = [];
            foreach ($variants as $name => $v) {
                $list[] = $v + ['default' => $name === $default, 'preview' => [], 'colours' => ['surface' => null, 'fill' => null, 'text' => null, 'border' => null, 'shadow' => null]];
            }
            $label = is_string($g['label'] ?? null) && trim($g['label']) !== '' ? trim($g['label']) : ucfirst($key);
            $out[] = ['group' => 'component.' . $key, 'key' => $key, 'label' => $label, 'default' => $default, 'tokens' => [], 'variants' => $list];
        }
        usort($out, fn ($a, $b) => strcmp($a['group'], $b['group']));

        return $out;
    }
}
