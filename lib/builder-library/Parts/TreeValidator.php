<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Parts;

use BisonDigital\VariflowBuilder\Library\Page\FieldSettings;
use BisonDigital\VariflowBuilder\Library\Page\PageTree;
use BisonDigital\VariflowBuilder\Library\Page\Limits;
use BisonDigital\VariflowBuilder\Library\Page\Restrictions;
use BisonDigital\VariflowBuilder\Library\Tokens\MotionPresets;
use BisonDigital\VariflowBuilder\Library\Tokens\TokenSource;
use BisonDigital\VariflowBuilder\Library\Tokens\Where;

/**
 * Checks a tree (a page's, a pattern's, or a section's starting layouts) in the shape a page
 * stores (PageTree):
 *
 *   section  {"section": "hero", "look"?, "variant"?, "appearance"?, "fields"?, "layouts": [layout…]}
 *            ("id", "pattern", "patternVersion", "patternSource" and "lock" are what a page adds;
 *            "detachedFrom" a detached copy's history, B5; allowed)
 *   layout   {"preset": "8/4", "columns": [[item…], [item…]], "order"?: "reverse", "appearance"?:
 *            {"entrance": "motion:rise"} (M3, when its section offers an entrance)}, or (B4) custom
 *            spans: {"preset": "custom", "spans": [7, 5], "columns": …}, whole grid columns
 *   item     a component {"type": "heading", "look"?, "variant"?, "appearance"?, "fields"?, "children"?,
 *            "query"?, "pattern"?, "patternVersion"?} or a layout
 *
 * Sections are top level only; a section holds layouts; a layout has one array per column; a
 * column holds components, containers and layouts, never a section. Layouts nest at most
 * $maxDepth levels (a section's own layouts are level 1).
 *
 * Two passes over the same walk. Without a TokenSource it reports the structural rules; with one
 * (the live pass) only what needs the build: presets exist, columns match their spans, every
 * nested preset's minSlot and every component's minSpan fit the slot they sit in, and look,
 * variant and token values exist, and query controls' categories exist (with a ContentLookup).
 *
 * page() checks a whole page: its "v" and sections, and (pages only) that required fields are
 * filled in. The field's own rules (allowed shells, locks, ids) are PageValidator's; B7: given the
 * field's settings, the structural pass also reports components and layouts the field doesn't
 * allow (Restrictions: component_not_allowed, layout_not_allowed, content problems), and B9's
 * extras past its per-page limits (Limits: limit_exceeded, sections_exceeded, content problems).
 */
final class TreeValidator
{
    private const EPSILON = 0.0001;

    private IssueSink $sink;
    private bool $live;
    private int $columns = 12;
    private int $gridMinSpan = 1;
    /** @var array<string, array<string, mixed>> */
    private array $presets = [];
    /** The narrowest outer slot (page columns) the walked tree fits in. */
    private float $need = 0.0;
    /** @var array<string, true> control names offered by the parts the tree uses */
    private array $controlsUsed = [];
    /** Checking a page: required fields must be filled in. */
    private bool $page = false;
    /** M3: the section the walk is in (its entrance control is its layouts' too). */
    private ?Section $section = null;

    public function __construct(
        private readonly PartSet $set,
        private readonly int $maxDepth = 3,
        private readonly ?TokenSource $tokens = null,
        private readonly ?ContentLookup $content = null,
        // B5.5: ask the ContentLookup about picked entries (entry_unavailable). The renderer
        // doesn't: its entries query leaves unavailable ones out anyway, in one query.
        private readonly bool $entryFacts = true,
        // B7: the field's component and layout allow-lists (structural pass only).
        private readonly ?FieldSettings $field = null,
    ) {
        $this->live = $tokens !== null;
        $grid = $tokens?->grid();
        if ($grid !== null) {
            $this->columns = max(1, (int) $grid['columns']);
            $this->gridMinSpan = max(1, (int) ($grid['minSpan'] ?? 1));
            foreach ((array) $grid['presets'] as $preset) {
                $this->presets[(string) $preset['name']] = $preset;
            }
        }
    }

    /** @return list<Issue> */
    public function pattern(Pattern $pattern): array
    {
        $this->begin($pattern);
        foreach ($pattern->tree as $i => $node) {
            $p = "/tree/{$i}";
            if ($pattern->root === 'section') {
                if (! self::isNode($node) || ! array_key_exists('section', $node)) {
                    $this->structural('section_root', $p, 'A section pattern\'s tree is a list of sections ({"section": …, "layouts": [ … ]}).');
                    continue;
                }
                $this->section($node, $p);
            } else {
                $this->item($node, $p, 0, (float) $this->columns);
            }
        }
        if ($pattern->lock === Pattern::STRUCTURED && ! $this->live) {
            foreach ($pattern->editable as $i => $name) {
                if (! isset($this->controlsUsed[$name])) {
                    $this->structural('editable_unknown', "/editable/{$i}", sprintf('"%s" isn\'t an appearance option of any part in this pattern (%s).', $name, $this->controlsUsed === [] ? 'it has none' : implode(', ', array_keys($this->controlsUsed))));
                }
            }
        }
        if ($this->live && $pattern->root === 'content') {
            $pattern->minSlot = (int) max($this->gridMinSpan, ceil($this->need - self::EPSILON));
        }

        return $this->sink->issues;
    }

    /** A section part's own tree: the layouts it starts with (or always has, when fixed). @return list<Issue> */
    public function sectionTree(Section $section): array
    {
        $this->begin($section);
        $this->section = $section;
        foreach ($section->tree ?? [] as $i => $layout) {
            $this->layout($layout, "/tree/{$i}", 1, (float) $this->columns, $section);
        }

        return $this->sink->issues;
    }

    /**
     * A page's tree ({"v": 1, "sections": [ … ]}). Issues have file "page" and the node's JSON
     * pointer; there are no lines.
     *
     * @param array<string, mixed> $tree
     * @return list<Issue>
     */
    public function page(array $tree): array
    {
        $this->sink = new IssueSink('page');
        $this->section = null;
        $this->need = 0.0;
        $this->controlsUsed = [];
        $this->page = true;
        $this->keys($tree, '', ['v', 'sections'], ['sections'], 'a page');
        $v = $tree['v'] ?? 1;
        if (! is_int($v) || $v < 1) {
            $this->structural('bad_version', '/v', '"v" is the tree\'s version: 1.');
        } elseif ($v > PageTree::VERSION) {
            $this->structural('newer_version', '/v', sprintf('This page was saved by a newer Variflow Builder (tree v%d; this one reads v%d). Update Builder before editing it.', $v, PageTree::VERSION));

            return $this->sink->issues;
        }
        $sections = $tree['sections'] ?? [];
        if (! is_array($sections) || ! array_is_list($sections)) {
            $this->structural('bad_type', '/sections', '"sections" is a list of sections.');

            return $this->sink->issues;
        }
        foreach ($sections as $i => $node) {
            $p = "/sections/{$i}";
            if (! self::isNode($node) || ! array_key_exists('section', $node)) {
                $this->structural('section_root', $p, PageTree::isComponent($node) || PageTree::isLayout($node)
                    ? 'A page holds sections; components and layouts go in a section\'s layouts.'
                    : 'Each section is {"section": …, "layouts": [ … ]}.');
                continue;
            }
            $this->section($node, $p);
        }
        if (! $this->live && $this->field !== null) {
            foreach (Restrictions::inPage($this->field, $tree) as $found) {
                $this->structural($found['code'], $found['pointer'], Restrictions::message($this->field, $found, $this->set));
            }
            // B9: what's past the field's per-page limits (limit_exceeded, sections_exceeded).
            foreach (Limits::inPage($this->field, $tree) as $found) {
                $this->structural($found['code'], $found['pointer'], Limits::message($found, $this->set));
            }
        }

        return $this->sink->issues;
    }

    // -- nodes ------------------------------------------------------------------------------------

    /** @param array<string, mixed> $node */
    private function section(array $node, string $p): void
    {
        $this->keys($node, $p, ['id', 'section', 'pattern', 'patternVersion', 'patternSource', 'detachedFrom', 'lock', 'look', 'variant', 'appearance', 'fields', 'layouts'], ['section', 'layouts'], 'a section');
        $this->patternKeys($node, $p);
        $name = $node['section'] ?? null;
        $part = is_string($name) ? $this->set->section($name) : null;
        if (! is_string($name)) {
            $this->structural('bad_type', "{$p}/section", '"section" is a section shell\'s name.');
        } elseif ($part === null) {
            $this->structural('unknown_section', "{$p}/section", sprintf('There\'s no section shell "%s" (%s.section.json).%s', $name, $name, $this->set->component($name) !== null ? ' It\'s a component: components go in a layout\'s columns.' : ''));
        }
        if (array_key_exists('lock', $node) && ! in_array($node['lock'], Schema::LOCKS, true)) {
            $this->structural('bad_value', "{$p}/lock", 'lock is "locked", "structured" or "open".');
        }
        if ($part !== null) {
            $this->appearance($part, $node, $p);
            $this->fields($part, $node, $p);
        }
        // M3: the shell whose entrance control its layouts (nested ones too) share.
        $this->section = $part;
        $layouts = $node['layouts'] ?? null;
        if (! is_array($layouts) || ! array_is_list($layouts)) {
            if (array_key_exists('layouts', $node)) {
                $this->structural('bad_type', "{$p}/layouts", '"layouts" is a list of layouts.');
            }

            return;
        }
        foreach ($layouts as $i => $layout) {
            $this->layout($layout, "{$p}/layouts/{$i}", 1, (float) $this->columns, $part);
        }
    }

    private function layout(mixed $node, string $p, int $depth, float $slot, ?Section $restrict = null): void
    {
        if (! self::isNode($node)) {
            $this->structural('bad_node', $p, 'A layout is {"preset": …, "columns": [[ … ], [ … ]]}.');

            return;
        }
        $this->keys($node, $p, ['id', 'preset', 'spans', 'columns', 'order', 'appearance'], ['preset', 'columns'], 'a layout');
        $this->layoutAppearance($node, $p, $this->section);
        if (array_key_exists('order', $node) && $node['order'] !== 'reverse') {
            $this->structural('bad_value', "{$p}/order", 'order is "reverse" (the columns stack last first on phones), or left out.');
        }
        if ($depth > $this->maxDepth) {
            $this->structural('too_deep', $p, sprintf('Layouts nest %d levels deep here; the most is %d.', $depth, $this->maxDepth));
        }
        $name = $node['preset'] ?? null;
        $preset = null;
        if (! is_string($name)) {
            if (array_key_exists('preset', $node)) {
                $this->structural('bad_type', "{$p}/preset", '"preset" is a layout preset\'s name ("8/4").');
            }
        } else {
            if ($restrict?->presets !== null && ! in_array($name, $restrict->presets, true)) {
                $this->structural('preset_not_allowed', "{$p}/preset", sprintf('The %s section allows only these presets: %s.', $restrict->name, implode(', ', $restrict->presets)));
            }
            $preset = $name === self::CUSTOM ? $this->custom($node, $p) : ($this->presets[$name] ?? null);
            if ($name !== self::CUSTOM && array_key_exists('spans', $node)) {
                $this->structural('bad_value', "{$p}/spans", '"spans" goes with "preset": "custom" only; a preset has its own spans.');
            }
            if ($this->live && $this->presets !== [] && $preset === null && $name !== self::CUSTOM) {
                $this->liveIssue('preset_missing', "{$p}/preset", sprintf('%s has no layout preset "%s" (it has %s).', Where::cap($this->tokens), $name, implode(', ', array_keys($this->presets))));
            }
            if ($preset !== null) {
                $minSlot = (int) $preset['minSlot'];
                $this->require((float) $minSlot, $slot);
                if ($minSlot > $slot + self::EPSILON) {
                    $this->liveIssue('preset_too_wide', $name === self::CUSTOM ? "{$p}/spans" : "{$p}/preset", $name === self::CUSTOM
                        ? sprintf('Spans %s need a slot of %d columns (so no column is narrower than %d); here they sit in %s.', implode(' / ', $preset['spans']), $minSlot, $this->gridMinSpan, self::cols($slot))
                        : sprintf('Preset "%s" needs a slot of %d columns (its minSlot); here it sits in %s.', $name, $minSlot, self::cols($slot)));
                }
            }
        }
        $columns = $node['columns'] ?? null;
        if (! is_array($columns) || ! array_is_list($columns)) {
            if (array_key_exists('columns', $node)) {
                $this->structural('bad_type', "{$p}/columns", '"columns" is a list with one list of items per column.');
            }

            return;
        }
        // B6a: a multi-column layout's phone order is something a structured pattern can list in
        // "editable"; so is "swap" (B10: its copies may mirror the layout, LockRules).
        if (count($columns) > 1) {
            $this->controlsUsed['order'] = true;
            $this->controlsUsed['swap'] = true;
        }
        $spans = $preset === null ? null : array_map('intval', (array) $preset['spans']);
        if ($spans !== null && count($spans) !== count($columns)) {
            $this->liveIssue('columns_mismatch', "{$p}/columns", $name === self::CUSTOM
                ? sprintf('"spans" lists %d column%s; this layout gives %d.', count($spans), count($spans) === 1 ? '' : 's', count($columns))
                : sprintf('Preset "%s" has %d column%s; this layout gives %d.', $name, count($spans), count($spans) === 1 ? '' : 's', count($columns)));
        }
        foreach ($columns as $c => $items) {
            $cp = "{$p}/columns/{$c}";
            if (! is_array($items) || ! array_is_list($items)) {
                $this->structural('bad_type', $cp, 'Each column is a list of items: components and layouts.');
                continue;
            }
            $width = $spans !== null && isset($spans[$c]) ? $slot * $spans[$c] / $this->columns : null;
            foreach ($items as $j => $item) {
                $this->item($item, "{$cp}/{$j}", $depth, $width);
            }
        }
    }

    /** A layout's "preset" for custom spans (B4: a column divider dragged to a stop no preset has). */
    public const CUSTOM = 'custom';

    /**
     * Custom spans as a preset ({spans, minSlot}), or null when they're not usable. Structural:
     * a list of two or more whole numbers, each at least 1. Live: they add up to the grid's
     * columns; minSlot is the slot where no column is narrower than grid.minSpan.
     *
     * @param array<string, mixed> $node
     * @return array{spans: list<int>, minSlot: int}|null
     */
    private function custom(array $node, string $p): ?array
    {
        $spans = $node['spans'] ?? null;
        $ok = is_array($spans) && array_is_list($spans) && count($spans) >= 2;
        foreach ($ok ? $spans : [] as $s) {
            $ok = $ok && is_int($s) && $s >= 1;
        }
        if (! $ok) {
            $this->structural(array_key_exists('spans', $node) ? 'bad_value' : 'missing_key', "{$p}/spans", 'A layout with "preset": "custom" needs "spans": two or more whole numbers of grid columns ([7, 5]).');

            return null;
        }
        if (! $this->live || $this->presets === []) {
            return null;
        }
        if (array_sum($spans) !== $this->columns) {
            $this->liveIssue('bad_spans', "{$p}/spans", sprintf('"spans" add up to %d; the grid has %d columns.', array_sum($spans), $this->columns));

            return null;
        }

        // Not capped at the grid's columns as a preset's is (GridReader already keeps a preset's
        // spans at grid.minSpan or more): a span narrower than that never fits.
        return ['spans' => $spans, 'minSlot' => (int) ceil($this->gridMinSpan * $this->columns / max(1, min($spans)) - self::EPSILON)];
    }

    /** Something a column holds: a component, a container or a layout. $slot is null when unknown. */
    private function item(mixed $node, string $p, int $depth, ?float $slot): void
    {
        if (! self::isNode($node)) {
            $this->structural('bad_node', $p, 'Each item is a component ({"type": …}) or a layout ({"preset": …, "columns": …}).');

            return;
        }
        if (array_key_exists('section', $node)) {
            $this->structural('section_not_allowed', $p, 'Sections are top level only: a column can\'t hold a section.');

            return;
        }
        if (array_key_exists('preset', $node) && ! array_key_exists('type', $node)) {
            $this->layout($node, $p, $depth + 1, $slot ?? (float) $this->columns);

            return;
        }
        if (! array_key_exists('type', $node)) {
            $this->structural('bad_node', $p, 'Each item is a component ({"type": …}) or a layout ({"preset": …, "columns": …}).');

            return;
        }
        $this->component($node, $p, $slot);
    }

    /** @param array<string, mixed> $node */
    private function component(array $node, string $p, ?float $slot): void
    {
        $this->keys($node, $p, ['id', 'type', 'look', 'variant', 'appearance', 'fields', 'children', 'query', 'pattern', 'patternVersion', 'patternSource', 'detachedFrom'], ['type'], 'a component');
        $this->patternKeys($node, $p);
        $name = $node['type'];
        $part = is_string($name) ? $this->set->component($name) : null;
        if (! is_string($name)) {
            $this->structural('bad_type', "{$p}/type", '"type" is a component\'s name.');

            return;
        }
        if ($part === null) {
            $this->structural('unknown_component', "{$p}/type", sprintf('There\'s no component "%s" (%s.component.json).%s', $name, $name, $this->set->section($name) !== null ? ' It\'s a section shell: sections are top level only.' : ''));

            return;
        }
        $this->appearance($part, $node, $p);
        $this->fields($part, $node, $p);
        $this->query($part, $node, $p);
        if ($slot !== null && $this->live) {
            $min = $part->effectiveMinSpan($this->gridMinSpan);
            $this->require((float) $min, $slot);
            if ($min > $slot + self::EPSILON) {
                $this->liveIssue('too_narrow', "{$p}/type", sprintf('%s needs at least %d columns (minSpan); here it sits in %s.', $name, $min, self::cols($slot)));
            }
        }
        if (! array_key_exists('children', $node)) {
            if ($part->isContainer() && $part->minChildren > 0) {
                $this->structural('children_count', $p, sprintf('%s holds at least %d item%s.', $name, $part->minChildren, $part->minChildren === 1 ? '' : 's'));
            }

            return;
        }
        $children = $node['children'];
        if (! $part->isContainer()) {
            $this->structural('not_a_container', "{$p}/children", sprintf('%s isn\'t a container (its schema has no "children").', $name));

            return;
        }
        if (! is_array($children) || ! array_is_list($children)) {
            $this->structural('bad_type', "{$p}/children", '"children" is a list of components.');

            return;
        }
        $count = count($children);
        if ($count < $part->minChildren || ($part->maxChildren !== null && $count > $part->maxChildren)) {
            $this->structural('children_count', "{$p}/children", sprintf('%s holds %s item%s; this has %d.', $name, $part->maxChildren === null ? 'at least ' . $part->minChildren : $part->minChildren . '–' . $part->maxChildren, ($part->maxChildren ?? $part->minChildren) === 1 ? '' : 's', $count));
        }
        foreach ($children as $i => $child) {
            $cp = "{$p}/children/{$i}";
            if (! self::isNode($child) || ! array_key_exists('type', $child)) {
                $this->structural('bad_child', $cp, sprintf('%s holds components ({"type": …}), not layouts or sections.', $name));
                continue;
            }
            if (is_string($child['type']) && ! $part->accepts($child['type']) && $this->set->component($child['type']) !== null) {
                $this->structural('child_not_accepted', "{$cp}/type", sprintf('%s accepts only: %s.', $name, implode(', ', (array) $part->accepts)));
            }
            $this->component($child, $cp, $slot);
        }
    }

    // -- values -----------------------------------------------------------------------------------

    /** look and variant on the node, other controls under "appearance". @param array<string, mixed> $node */
    private function appearance(Part $part, array $node, string $p): void
    {
        foreach ($part->controls as $name => $_) {
            $this->controlsUsed[$name] = true;
        }
        if (array_key_exists('look', $node)) {
            $look = $part->controls['look'] ?? null;
            $v = $node['look'];
            if ($look === null) {
                $this->structural('control_not_offered', "{$p}/look", sprintf('%s offers no look.', $part->name));
            } elseif (! is_string($v) || ! str_starts_with($v, 'scheme:')) {
                $this->structural('bad_value', "{$p}/look", 'look is a scheme reference: "scheme:dark".');
            } else {
                $scheme = substr($v, 7);
                if ($look->schemes !== null && ! in_array($scheme, $look->schemes, true)) {
                    $this->structural('bad_value', "{$p}/look", sprintf('%s offers only these schemes: %s.', $part->name, implode(', ', $look->schemes)));
                }
                if ($this->live && ! $this->tokens->has($v)) {
                    $this->liveIssue('value_missing', "{$p}/look", sprintf('%s has no scheme "%s".', Where::cap($this->tokens), $scheme));
                }
            }
        }
        if (array_key_exists('variant', $node)) {
            $variant = $part->controls['variant'] ?? null;
            $v = $node['variant'];
            if ($variant === null) {
                $this->structural('control_not_offered', "{$p}/variant", sprintf('%s offers no variant.', $part->name));
            } elseif (! is_string($v) || ! str_starts_with($v, $variant->variantKey() . ':')) {
                $this->structural('bad_value', "{$p}/variant", sprintf('variant is one of %s\'s variants: "%s:…".', $variant->variantGroup(), $variant->variantKey()));
            } elseif ($this->live && ! $this->tokens->has($v)) {
                $this->liveIssue('value_missing', "{$p}/variant", sprintf('%s has no variant "%s".', Where::cap($this->tokens), $v));
            }
        }
        if (! array_key_exists('appearance', $node)) {
            return;
        }
        $values = $node['appearance'];
        if (! is_array($values) || ($values !== [] && array_is_list($values))) {
            $this->structural('bad_type', "{$p}/appearance", '"appearance" is an object: control name => value.');

            return;
        }
        foreach ($values as $name => $v) {
            $vp = "{$p}/appearance/{$name}";
            $control = $part->controls[$name] ?? null;
            if (in_array($name, ['look', 'variant'], true)) {
                $this->structural('bad_key', $vp, sprintf('%s goes on the node itself ("%s": …), not under appearance.', $name, $name));
                continue;
            }
            if ($control === null) {
                $this->structural('control_not_offered', $vp, sprintf('%s has no appearance option "%s"%s.', $part->name, $name, $part->controls === [] ? '' : ' (it has ' . implode(', ', array_keys($part->controls)) . ')'));
                continue;
            }
            if ($control->isMotion()) {
                $this->motionValue($control, $v, $vp, $part->name);
                continue;
            }
            if (! is_string($v)) {
                $this->structural('bad_type', $vp, "{$name} is a string.");
                continue;
            }
            if ($control->kind === Control::CONTAINER) {
                if (! in_array($v, $control->allowed, true)) {
                    $this->structural('bad_value', $vp, sprintf('%s is one of: %s.', $name, implode(', ', $control->allowed)));
                }
                continue;
            }
            if (($free = FreeValue::describe($v)) !== null) {
                $this->structural('free_value', $vp, sprintf('"%s" is %s. Pick a token from %s.', $v, $free, $control->groupLabel()));
            } elseif (! $control->holds($v)) {
                $this->structural('bad_value', $vp, count($control->tokenGroups()) > 1
                    ? sprintf('%s is a token in one of %s.', $name, $control->groupLabel())
                    : sprintf('%s is a token in %s ("%s.…").', $name, $control->group, $control->group));
            } elseif ($this->live && ! $this->tokens->has($v, $control->type)) {
                $this->liveIssue('value_missing', $vp, sprintf('%s has no %stoken "%s".', Where::cap($this->tokens), $control->type !== null ? $control->type . ' ' : '', $v));
            }
        }
    }

    /**
     * M3: an entrance or interaction value ("motion:rise", or "none" over a default), or a
     * stagger (true or false). Live, with Integration API 7: the preset is in the build and of the
     * control's kind (motion_missing; the renderer still shows the node, without it). Below API
     * 7 motion isn't checked against the build: it's hidden.
     */
    private function motionValue(Control $control, mixed $v, string $vp, string $owner): void
    {
        if ($control->kind === Control::STAGGER) {
            if (! is_bool($v)) {
                $this->structural('bad_type', $vp, 'stagger is true or false.');
            }

            return;
        }
        if ($v === Control::NONE) {
            return;
        }
        $name = MotionPresets::name($v);
        if ($name === null || preg_match(Schema::PRESET, $name) !== 1) {
            $this->structural('bad_value', $vp, sprintf('%s is a motion preset reference ("motion:rise"), or "none".', $control->name));

            return;
        }
        if (! $control->offers($name)) {
            $this->structural('bad_value', $vp, sprintf('%s offers only these presets for %s: %s.', $owner, $control->name, implode(', ', (array) $control->motions)));
        }
        if (! $this->live) {
            return;
        }
        $all = MotionPresets::of($this->tokens);
        if ($all === null) {
            return;
        }
        $kind = MotionPresets::KINDS[$control->kind];
        if (! isset($all[$name])) {
            $this->liveIssue('motion_missing', $vp, sprintf('%s has no motion preset "%s".', Where::cap($this->tokens), $name));
        } elseif ($all[$name]['kind'] !== $kind) {
            $this->liveIssue('motion_missing', $vp, sprintf('"%s" is an %s preset, not an %s.', $name, $all[$name]['kind'], $kind));
        }
    }

    /**
     * M3: a layout's appearance: only an entrance, offered when its section's shell has one (the
     * same presets; "none" by default, whatever the section's own default is).
     *
     * @param array<string, mixed> $node
     */
    private function layoutAppearance(array $node, string $p, ?Section $section): void
    {
        // A content pattern's layouts have no section until they're inserted: any entrance (the
        // page they land in is checked against its section).
        $entrance = $section === null ? new Control(Control::ENTRANCE, Control::ENTRANCE, 'Entrance', Control::NONE, '') : ($section->controls[Control::ENTRANCE] ?? null);
        if ($entrance !== null) {
            $this->controlsUsed[Control::ENTRANCE] = true;
        }
        if (! array_key_exists('appearance', $node)) {
            return;
        }
        $values = $node['appearance'];
        if (! is_array($values) || ($values !== [] && array_is_list($values))) {
            $this->structural('bad_type', "{$p}/appearance", '"appearance" is an object: control name => value.');

            return;
        }
        foreach ($values as $name => $v) {
            $vp = "{$p}/appearance/{$name}";
            if ($name !== Control::ENTRANCE || $entrance === null) {
                $this->structural('control_not_offered', $vp, $name === Control::ENTRANCE
                    ? sprintf('This layout\'s section%s offers no entrance, so its layouts have none.', $section === null ? '' : ' (' . $section->name . ')')
                    : sprintf('A layout\'s only appearance option is "entrance"; "%s" isn\'t one.', $name));
                continue;
            }
            $layout = new Control(Control::ENTRANCE, Control::ENTRANCE, $entrance->label, Control::NONE, $entrance->pointer, motions: $entrance->motions);
            $this->motionValue($layout, $v, $vp, 'This layout');
        }
    }

    /** @param array<string, mixed> $node */
    private function fields(Part $part, array $node, string $p): void
    {
        if ($this->page) {
            $values = is_array($node['fields'] ?? null) ? $node['fields'] : [];
            foreach ($part->fields as $field) {
                // B6a: a field its showWhen hides isn't required (its value is kept, not checked as missing).
                if ($field->required && $field->shown($values, $part) && self::isEmpty($values[$field->name] ?? $field->default)) {
                    $this->structural('required', array_key_exists($field->name, $values) ? "{$p}/fields/{$field->name}" : $p, sprintf('%s (%s) is required.', $field->label, $field->name));
                }
            }
        }
        if (! array_key_exists('fields', $node)) {
            return;
        }
        $values = $node['fields'];
        if (! is_array($values) || ($values !== [] && array_is_list($values))) {
            $this->structural('bad_type', "{$p}/fields", '"fields" is an object: field name => value.');

            return;
        }
        foreach ($values as $name => $v) {
            $fp = "{$p}/fields/{$name}";
            $field = $part->field((string) $name);
            if ($field === null) {
                $this->structural('unknown_field', $fp, sprintf('%s has no field "%s"%s.', $part->name, $name, $part->fields === [] ? '' : ' (it has ' . implode(', ', array_map(fn (Field $f) => $f->name, $part->fields)) . ')'));
                continue;
            }
            $problem = self::fieldValueProblem($field, $v);
            if ($problem !== null) {
                $this->structural(self::fieldValueCode($field, $v), $fp, $problem);
            }
            if ($field->type === 'entries' && Picks::shapeProblem($field, $v) === null) {
                $this->picks($field, $v, $fp);
            }
        }
    }

    /**
     * B5.5, the live pass on a page: each picked entry that's deleted, on another site or outside
     * the field's channels is entry_unavailable (content: it renders without it). One that's
     * closed, scheduled or expired is only switched off (Picks::SWITCHED_OFF): no problem.
     * Patterns keep their IDs as they are (they may come from another site).
     */
    private function picks(Field $field, mixed $value, string $fp): void
    {
        if (! $this->live || ! $this->page || ! $this->entryFacts || $this->content === null) {
            return;
        }
        $ids = Picks::ids($value);
        if ($ids === []) {
            return;
        }
        $facts = $this->content->entryFacts($ids);
        $siteId = $this->content->siteId();
        $now = time();
        foreach ($ids as $id) {
            $fact = $facts[$id] ?? null;
            $why = Picks::why($fact, $field, $siteId, $now);
            if ($why !== null && ! Picks::switchedOff($why)) {
                $this->liveIssue('entry_unavailable', $fp, Picks::message($field, $id, $why, $fact));
            }
        }
    }

    /** A page's query control values for a query component: {"topic": "gear-care", "limit": 4}. @param array<string, mixed> $node */
    private function query(Component $part, array $node, string $p): void
    {
        if (! array_key_exists('query', $node)) {
            return;
        }
        $qp = "{$p}/query";
        $values = $node['query'];
        if ($part->query === null) {
            $this->structural('not_a_query', $qp, sprintf('%s isn\'t a query component (its schema has no "query").', $part->name));

            return;
        }
        if (! is_array($values) || ($values !== [] && array_is_list($values))) {
            $this->structural('bad_type', $qp, '"query" is an object: control name => value.');

            return;
        }
        $controls = $part->query->controls;
        foreach ($values as $name => $v) {
            $vp = "{$qp}/{$name}";
            $control = $controls[$name] ?? null;
            if ($control === null) {
                $this->structural('unknown_control', $vp, sprintf('%s has no query control "%s"%s.', $part->name, $name, $controls === [] ? ' (editors get none)' : ' (it has ' . implode(', ', array_keys($controls)) . ')'));
                continue;
            }
            if ($control['type'] === 'limit') {
                if (! is_int($v) || $v < 1 || $v > $part->query->maxLimit) {
                    // A whole number out of range is content (B5, SavePolicy; rendering clamps
                    // it); anything else is the wrong shape.
                    $this->structural(is_int($v) ? 'limit_range' : 'bad_type', $vp, sprintf('%s is a whole number from 1 to %d (the schema\'s maxLimit).', $name, $part->query->maxLimit));
                }
                continue;
            }
            // A category control: a category ID or URL title (a list of them when "multiple"), or null for any.
            if ($v === null) {
                continue;
            }
            $list = $control['multiple'] && is_array($v) && array_is_list($v) ? $v : [$v];
            if (! $control['multiple'] && is_array($v)) {
                $this->structural('bad_type', $vp, sprintf('%s takes one category (its schema doesn\'t say "multiple").', $name));
                continue;
            }
            foreach ($list as $one) {
                if (! (is_int($one) && $one > 0) && ! (is_string($one) && preg_match('/^[a-z0-9_-]+$/i', $one) === 1)) {
                    $this->structural('bad_type', $vp, sprintf('%s is a category\'s ID or URL title, or null for any.', $name));
                    continue 2;
                }
                if ($this->live && $this->content !== null && ! $this->content->category($control['group'], $one)) {
                    $this->liveIssue('category_missing', $vp, sprintf('The category group "%s" has no category "%s".', $control['group'], $one));
                }
            }
        }
    }

    /**
     * "pattern", "patternVersion" and (B5) "patternSource" on a copy of a pattern; "detachedFrom"
     * ({"pattern", "version"?, "source"?}) on a detached one.
     *
     * @param array<string, mixed> $node
     */
    private function patternKeys(array $node, string $p): void
    {
        if (array_key_exists('pattern', $node) && (! is_string($node['pattern']) || preg_match(Schema::SLUG, $node['pattern']) !== 1)) {
            $this->structural('bad_type', "{$p}/pattern", '"pattern" is the name of the pattern this was inserted from.');
        }
        if (array_key_exists('patternVersion', $node) && (! is_int($node['patternVersion']) || $node['patternVersion'] < 1)) {
            $this->structural('bad_type', "{$p}/patternVersion", '"patternVersion" is the pattern\'s version when it was inserted: a whole number.');
        }
        foreach (['patternVersion', 'patternSource'] as $key) {
            if (array_key_exists($key, $node) && ! array_key_exists('pattern', $node)) {
                $this->structural('missing_key', $p, sprintf('"%s" goes with "pattern".', $key));
            }
        }
        if (array_key_exists('patternSource', $node) && ! in_array($node['patternSource'], [Pattern::SOURCE_FILE, Pattern::SOURCE_DB], true)) {
            $this->structural('bad_value', "{$p}/patternSource", '"patternSource" is "file" (a pattern file) or "db" (saved in the editor).');
        }
        if (array_key_exists('detachedFrom', $node)) {
            $d = $node['detachedFrom'];
            $ok = is_array($d) && ! array_is_list($d) && array_diff(array_keys($d), ['pattern', 'version', 'source']) === []
                && is_string($d['pattern'] ?? null) && preg_match(Schema::SLUG, $d['pattern']) === 1
                && (! array_key_exists('version', $d) || (is_int($d['version']) && $d['version'] >= 1))
                && (! array_key_exists('source', $d) || in_array($d['source'], [Pattern::SOURCE_FILE, Pattern::SOURCE_DB], true));
            if (! $ok) {
                $this->structural('bad_type', "{$p}/detachedFrom", '"detachedFrom" is where a detached copy came from: {"pattern": <name>, "version": <n>, "source": "file" | "db"}.');
            }
            if (array_key_exists('pattern', $node)) {
                $this->structural('bad_value', "{$p}/detachedFrom", 'A copy is either linked to its pattern ("pattern") or detached from it ("detachedFrom"), not both.');
            }
        }
    }

    public static function isEmpty(mixed $v): bool
    {
        // B5.5: an entries field with nothing picked ([]) is empty too.
        if ($v === null || $v === false || $v === [] || (is_string($v) && trim($v) === '')) {
            return true;
        }

        if (is_array($v) && array_key_exists('file', $v)) {
            return self::isEmpty($v['file']);
        }

        return is_array($v) && array_key_exists('url', $v) && trim((string) $v['url']) === '';
    }

    /**
     * The code for fieldValueProblem's problem: "too_long" (text over its maxLength),
     * "out_of_range" (a number outside its min/max) and "entries_count" (B5.5: picks outside an
     * entries field's min/max) are content (a save can go through under the
     * field's "When the page has problems" setting, SavePolicy); any other is "bad_field_value",
     * a value of the wrong shape (always refused).
     */
    public static function fieldValueCode(Field $field, mixed $v): string
    {
        if (in_array($field->type, ['text', 'textarea', 'richtext', 'url'], true) && is_string($v)) {
            return 'too_long';
        }
        if ($field->type === 'number' && (is_int($v) || is_float($v))) {
            return 'out_of_range';
        }
        // B5.5: too few or too many picks is content; IDs that aren't IDs, or twice, aren't.
        if ($field->type === 'entries' && Picks::shapeProblem($field, $v) === null) {
            return 'entries_count';
        }

        return 'bad_field_value';
    }

    /** Why $v can't be stored in $field, or null. */
    public static function fieldValueProblem(Field $field, mixed $v): ?string
    {
        switch ($field->type) {
            case 'text':
            case 'textarea':
            case 'richtext':
            case 'url':
                if (! is_string($v)) {
                    return sprintf('%s is a %s field: its value is a string.', $field->name, $field->type);
                }
                $max = $field->options['maxLength'] ?? null;
                if (is_int($max) && mb_strlen($v) > $max) {
                    return sprintf('%s is %d characters; its maxLength is %d.', $field->name, mb_strlen($v), $max);
                }

                return null;
            case 'link':
                if ($v === null) {
                    return null;
                }
                if (! is_array($v) || array_diff(array_keys($v), ['url', 'label']) !== [] || ! is_string($v['url'] ?? '') || ! is_string($v['label'] ?? '')) {
                    return sprintf('%s is a link: {"url": "…", "label": "…"}.', $field->name);
                }

                return null;
            case 'image':
                if ($v === null || is_int($v) || is_string($v)) {
                    return null;
                }
                // With alt text: {"file": <ID or path>, "alt": "…"} (B2); decorative: {"file": …, "decorative": true}.
                if (is_array($v) && ! array_is_list($v) && array_diff(array_keys($v), ['file', 'alt', 'decorative']) === [] && (is_int($v['file'] ?? null) || is_string($v['file'] ?? null)) && is_string($v['alt'] ?? '') && is_bool($v['decorative'] ?? false)) {
                    return null;
                }

                return sprintf('%s is an image: a file ID, path or "asset:<name>", {"file": …, "alt": "…"}, {"file": …, "decorative": true}, or null.', $field->name);
            case 'select':
                $values = array_column((array) ($field->options['options'] ?? []), 'value');

                return is_string($v) && in_array($v, $values, true) ? null : sprintf('%s is one of: %s.', $field->name, implode(', ', $values));
            case 'toggle':
                return is_bool($v) ? null : sprintf('%s is true or false.', $field->name);
            case 'number':
                if ($v === null) {
                    return null;
                }
                if (! is_int($v) && ! is_float($v)) {
                    return sprintf('%s is a number.', $field->name);
                }
                if ((isset($field->options['min']) && $v < $field->options['min']) || (isset($field->options['max']) && $v > $field->options['max'])) {
                    return sprintf('%s is outside its min/max.', $field->name);
                }

                return null;
            case 'entries':
                return Picks::shapeProblem($field, $v) ?? Picks::countProblem($field, $v);
        }

        return null;
    }

    // -- helpers ----------------------------------------------------------------------------------

    private function begin(Part $part): void
    {
        $this->section = null;
        $this->sink = new IssueSink($part->file, $part->lines);
        $this->need = 0.0;
        $this->controlsUsed = [];
        $this->page = false;
    }

    /** Something needs $columns where $slot is available: the outer slot must be at least this. */
    private function require(float $columns, float $slot): void
    {
        if ($slot > 0) {
            $this->need = max($this->need, $columns * $this->columns / $slot);
        }
    }

    /**
     * @param array<string, mixed> $node
     * @param list<string>         $allowed
     * @param list<string>         $required
     */
    private function keys(array $node, string $p, array $allowed, array $required, string $what): void
    {
        foreach (array_keys($node) as $key) {
            if (! in_array((string) $key, $allowed, true)) {
                $this->structural('unknown_key', $p . '/' . $key, sprintf('Unknown key "%s" in %s (allowed: %s).', $key, $what, implode(', ', $allowed)));
            }
        }
        foreach ($required as $key) {
            if (! array_key_exists($key, $node)) {
                $this->structural('missing_key', $p, sprintf('%s needs "%s".', ucfirst($what), $key));
            }
        }
    }

    private function structural(string $code, string $p, string $message): void
    {
        if (! $this->live) {
            $this->sink->error($code, $p, $message);
        }
    }

    private function liveIssue(string $code, string $p, string $message): void
    {
        if ($this->live) {
            $this->sink->error($code, $p, $message);
        }
    }

    private static function isNode(mixed $v): bool
    {
        return is_array($v) && ($v === [] || ! array_is_list($v));
    }

    private static function cols(float $n): string
    {
        $s = abs($n - round($n)) < self::EPSILON ? (string) (int) round($n) : rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');

        return $s . ' column' . ($s === '1' ? '' : 's');
    }
}
