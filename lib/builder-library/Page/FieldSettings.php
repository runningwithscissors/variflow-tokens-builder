<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Page;

/**
 * A Builder field's settings: what editors may put on the page. Stored with the field (EE's
 * field_settings); defaults for anything missing.
 *
 *   sections        allowed section shells: null = all
 *   patterns        allowed section patterns: null = all
 *   openSections    editors may add sections that aren't from a pattern (default no)
 *   defaultSection  the shell a drop on an empty page makes (B4), or null
 *   maxDepth        how deep layouts nest (default: $config['variflow_builder_max_depth'], else 3)
 *   dividers        "presets" (column dividers snap to presets) or "any" (B4; stored now)
 *   allowDetach     editors may detach a locked or structured pattern copy (default no)
 *   problems        when the page has problems (B5, SavePolicy): "refuse", "drafts" or "warn".
 *                   A new field's form starts at "drafts" (NEW_FIELD_PROBLEMS, the follow-up after
 *                   B5.5); a field with nothing stored (saved before B5) still means "refuse"
 *   components      B7: allowed components: null = all (so ones added to _sections/ later are
 *                   allowed too)
 *   layouts         B7: allowed layout presets: null = any (custom spans included); a list = only
 *                   those presets; [] = none, "single-column mode": every section holds one
 *                   one-column layout editors can't change, and nothing nests
 *
 *   limits          B9: the most of a component or section shell per page, keyed by kind
 *                   ("section:hero" => 1, "component:quote" => 2; 1: only once); [] = no limits.
 *                   A shell and a component may share a name, so each has its own. A bare name
 *                   (saved by B9 builds before 2026-11-27) limits both.
 *   maxSections     B9: the most sections per page, or null (no limit)
 *
 * A field saved before B7 has neither key, so both mean all: nothing an editor could do before is
 * taken away until an admin changes the field. What the lists mean for a page, a pattern or a
 * shell is Restrictions' (CMS-neutral); the form and storage are the platform's glue. B9's limits
 * are the same: a field saved before B9 has none, and what they mean is Limits'.
 */
final class FieldSettings
{
    public const DIVIDERS = ['presets', 'any'];
    public const MAX_DEPTH = 6;

    /** B9: the most a per-page limit may be (and the least, 1: "only once"). */
    public const LIMIT_MAX = 99;

    /** What a new field's "When the page has problems" starts at: Save drafts only. */
    public const NEW_FIELD_PROBLEMS = SavePolicy::DRAFTS;

    /**
     * @param list<string>|null $sections
     * @param list<string>|null $patterns
     * @param list<string>|null $components B7
     * @param list<string>|null $layouts    B7: preset names; [] for single-column mode
     * @param array<string, int> $limits    B9: kind:name => the most per page
     */
    public function __construct(
        public readonly ?array $sections = null,
        public readonly ?array $patterns = null,
        public readonly bool $openSections = false,
        public readonly ?string $defaultSection = null,
        public readonly int $maxDepth = 3,
        public readonly string $dividers = 'presets',
        public readonly bool $allowDetach = false,
        public readonly string $problems = SavePolicy::REFUSE,
        public readonly ?array $components = null,
        public readonly ?array $layouts = null,
        public readonly array $limits = [],
        public readonly ?int $maxSections = null,
    ) {
    }

    /** From stored settings (or a posted form, with the same keys). */
    public static function fromArray(array $s, int $defaultDepth = 3): self
    {
        $list = function (mixed $v): ?array {
            if ($v === null || $v === 'all' || $v === '' || $v === ['all']) {
                return null;
            }
            $out = [];
            foreach ((array) $v as $name) {
                if (is_string($name) && preg_match('/^[a-z][a-z0-9_]*$/', $name) === 1 && ! in_array($name, $out, true)) {
                    $out[] = $name;
                }
            }

            return $out;
        };
        $yes = fn (mixed $v): bool => $v === true || $v === 'y' || $v === '1' || $v === 1;
        $depth = (int) ($s['vfb_max_depth'] ?? $defaultDepth);
        $default = $s['vfb_default_section'] ?? null;

        return new self(
            $list($s['vfb_sections'] ?? null),
            $list($s['vfb_patterns'] ?? null),
            $yes($s['vfb_open_sections'] ?? 'n'),
            is_string($default) && preg_match('/^[a-z][a-z0-9_]*$/', $default) === 1 ? $default : null,
            max(1, min(self::MAX_DEPTH, $depth ?: $defaultDepth)),
            in_array($s['vfb_dividers'] ?? 'presets', self::DIVIDERS, true) ? (string) ($s['vfb_dividers'] ?? 'presets') : 'presets',
            $yes($s['vfb_allow_detach'] ?? 'n'),
            in_array($s['vfb_problems'] ?? null, SavePolicy::MODES, true) ? (string) $s['vfb_problems'] : SavePolicy::REFUSE,
            $list($s['vfb_components'] ?? null),
            self::layoutList($s['vfb_layouts'] ?? null),
            self::limitList($s['vfb_limits'] ?? null),
            self::limit($s['vfb_max_sections'] ?? null),
        );
    }

    /**
     * B9: one stored (or posted) limit: a whole number 1–LIMIT_MAX, else null (blank, 0, or not a
     * number: no limit. The settings form refuses those before they're stored).
     */
    public static function limit(mixed $v): ?int
    {
        if (is_string($v)) {
            $v = trim($v);
            if ($v === '' || preg_match('/^\d+$/', $v) !== 1) {
                return null;
            }
            $v = (int) $v;
        }
        if (! is_int($v) || $v < 1 || $v > self::LIMIT_MAX) {
            return null;
        }

        return $v;
    }

    /**
     * B9: the stored limits ({"section:hero": 1, "component:quote": 2}, or its JSON): kind:name =>
     * max, in key order, without blanks and keys that aren't part keys. A bare name ("hero", from
     * the first B9 builds) limits both kinds, unless a keyed one says otherwise.
     *
     * @return array<string, int>
     */
    public static function limitList(mixed $v): array
    {
        if (is_string($v)) {
            $v = json_decode($v, true);
        }
        if (! is_array($v)) {
            return [];
        }
        $out = [];
        $bare = [];
        foreach ($v as $key => $max) {
            $max = self::limit($max);
            if (! is_string($key) || $max === null) {
                continue;
            }
            if (preg_match('/^(section|component):[a-z][a-z0-9_]*$/', $key) === 1) {
                $out[$key] = $max;
            } elseif (preg_match('/^[a-z][a-z0-9_]*$/', $key) === 1) {
                $bare[$key] = $max;
            }
        }
        foreach ($bare as $name => $max) {
            $out += ['section:' . $name => $max, 'component:' . $name => $max];
        }
        ksort($out, SORT_STRING);

        return $out;
    }

    /** What "None" is stored as (single-column mode). */
    public const LAYOUTS_NONE = 'none';

    /** A grid preset's name, as core's GridReader allows it ("8/4", "3-across"). */
    private const PRESET_NAME = '#^[A-Za-z0-9][A-Za-z0-9_/-]{0,39}$#';

    /**
     * B7: the stored (or posted) layouts setting: null, "all" or "any" for any; "none" (or an
     * empty list, or ["none"]) for single-column mode; else the preset names.
     *
     * @return list<string>|null
     */
    public static function layoutList(mixed $v): ?array
    {
        if ($v === null || $v === '' || $v === 'all' || $v === 'any' || $v === ['all'] || $v === ['any']) {
            return null;
        }
        if ($v === self::LAYOUTS_NONE || $v === [self::LAYOUTS_NONE] || $v === []) {
            return [];
        }
        $out = [];
        foreach ((array) $v as $name) {
            if (is_string($name) && $name !== self::LAYOUTS_NONE && preg_match(self::PRESET_NAME, $name) === 1 && ! in_array($name, $out, true)) {
                $out[] = $name;
            }
        }

        return $out;
    }

    /**
     * A new field's settings: what's given, with NEW_FIELD_PROBLEMS when it doesn't say. Only for
     * a field being created (no field_id yet); a saved field's settings go through fromArray, so
     * one with nothing stored keeps meaning Refuse.
     *
     * @param array<string, mixed> $s
     */
    public static function forNewField(array $s, int $defaultDepth = 3): self
    {
        if (! in_array($s['vfb_problems'] ?? null, SavePolicy::MODES, true)) {
            $s['vfb_problems'] = self::NEW_FIELD_PROBLEMS;
        }

        return self::fromArray($s, $defaultDepth);
    }

    /** Is this a field being created? EE gives display_settings() field_id, empty until it's saved. @param array<string, mixed> $s */
    public static function isNew(array $s): bool
    {
        return empty($s['field_id']);
    }

    /** What EE stores in the field's settings. @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'vfb_sections' => $this->sections ?? 'all',
            'vfb_patterns' => $this->patterns ?? 'all',
            'vfb_open_sections' => $this->openSections ? 'y' : 'n',
            'vfb_default_section' => $this->defaultSection ?? '',
            'vfb_max_depth' => $this->maxDepth,
            'vfb_dividers' => $this->dividers,
            'vfb_allow_detach' => $this->allowDetach ? 'y' : 'n',
            'vfb_problems' => $this->problems,
            'vfb_components' => $this->components ?? 'all',
            'vfb_layouts' => $this->layouts === null ? 'all' : ($this->layouts === [] ? self::LAYOUTS_NONE : $this->layouts),
            'vfb_limits' => $this->limits,
            'vfb_max_sections' => $this->maxSections ?? '',
        ];
    }

    /** B9: the most of this component or shell per page, or null. */
    /** B9: the most per page of a part, by its key ("section:hero", "component:quote"), or null. */
    public function limitOf(string $key): ?int
    {
        return $this->limits[$key] ?? null;
    }

    /** B9: does the field limit anything per page? */
    public function limitsAnything(): bool
    {
        return $this->limits !== [] || $this->maxSections !== null;
    }

    public function allowsSection(string $name): bool
    {
        return $this->sections === null || in_array($name, $this->sections, true);
    }

    public function allowsPattern(string $name): bool
    {
        return $this->patterns === null || in_array($name, $this->patterns, true);
    }

    /** B7: may editors add this component? */
    public function allowsComponent(string $name): bool
    {
        return $this->components === null || in_array($name, $this->components, true);
    }

    /** B7: single-column mode ("None: content stacks in one column"). */
    public function singleColumn(): bool
    {
        return $this->layouts === [];
    }

    /** B7: any layout preset, custom spans (a divider dragged with ⌥) included. */
    public function anyLayout(): bool
    {
        return $this->layouts === null;
    }

    /**
     * B7: is a layout allowed here? $depth is its layout depth (a section's own layouts are 1),
     * $columns how many columns it has. Single-column mode allows only a section's own one-column
     * layouts (not custom spans); "only these" allows the listed presets at any depth the field's
     * maxDepth allows.
     */
    public function allowsLayout(string $preset, int $depth = 1, int $columns = 1): bool
    {
        if ($this->layouts === null) {
            return true;
        }
        if ($this->layouts === []) {
            return $depth === 1 && $columns === 1 && $preset !== 'custom';
        }

        return in_array($preset, $this->layouts, true);
    }

    /** B7: does the field restrict components or layouts at all? */
    public function restricts(): bool
    {
        return $this->components !== null || $this->layouts !== null;
    }
}
