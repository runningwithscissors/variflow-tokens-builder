<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Editor;

use BisonDigital\VariflowBuilder\Library\Page\FieldSettings;
use BisonDigital\VariflowBuilder\Library\Page\Limits;
use BisonDigital\VariflowBuilder\Library\Page\PageTree;
use BisonDigital\VariflowBuilder\Library\Page\Restrictions;
use BisonDigital\VariflowBuilder\Library\Parts\Component;
use BisonDigital\VariflowBuilder\Library\Parts\Control;
use BisonDigital\VariflowBuilder\Library\Parts\Field;
use BisonDigital\VariflowBuilder\Library\Parts\Part;
use BisonDigital\VariflowBuilder\Library\Parts\PartSet;
use BisonDigital\VariflowBuilder\Library\Parts\Pattern;
use BisonDigital\VariflowBuilder\Library\Parts\Picks;
use BisonDigital\VariflowBuilder\Library\Parts\Section;
use BisonDigital\VariflowBuilder\Library\Parts\Thumbnails;
use BisonDigital\VariflowBuilder\Library\Parts\TreeValidator;
use BisonDigital\VariflowBuilder\Library\Tokens\MotionPresets;
use BisonDigital\VariflowBuilder\Library\Tokens\TokenSource;
use BisonDigital\VariflowBuilder\Library\Tokens\Where;

/**
 * Everything the editor needs to draw and check a page, in one payload (the editor-data
 * endpoint): the parts with their fields, appearance and fit, the field's settings, the grid's
 * presets, the variants' and schemes' names with swatches, and one picker payload per distinct
 * appearance control (controls point at them by key; payloads whose choices are the same share
 * one list in `choiceSets`). No part trees but shells' (the server
 * makes inserts), no partials, no token values beyond swatches.
 *
 * The client mirrors only the cheap checks from this (what fits a column, what a container
 * holds, lock levels); the validate endpoint is the authority.
 *
 * B7: the field's component and layout allow-lists (settings.components, settings.layouts; each
 * component's `allowed`), patterns that hold something the field doesn't allow (`blocked`, the
 * reason, shown greyed out), the Library's group order (`groups`) and each part's `group`, and
 * the site icons the parts use (`icons`: cleaned SVG by name, for icons.js's registry).
 *
 * B9: each part's and pattern's Library thumbnail (`thumb`: {url, w, h}, EE's own URL; none when
 * it has none or its file is missing), a pattern's and shell's `shape` (its tree with only what
 * the schematic draws: sections, layouts' presets and columns, components' types and children),
 * the field's per-page limits (settings.limits, settings.maxSections) and, only when the field has
 * any, what each pattern holds of the limited parts (`holds`).
 */
final class EditorData
{
    /** @var array<string, array<string, mixed>> picker key => payload */
    private array $pickers = [];

    /** @var array<string, list<array<string, mixed>>> choice set key => a picker payload's choices */
    private array $choices = [];

    /** @var array<string, string> directories => file picker link */
    private array $files = [];

    /** @var array<string, array<string, mixed>> ref => a hidden token in a token control's groups, as a choice */
    private array $hidden = [];

    public function __construct(
        private readonly PartSet $set,
        private readonly FieldSettings $settings,
        private readonly ?TokenSource $tokens,
        private readonly EditorEnvironment $env,
        private readonly ?Thumbnails $thumbnails = null,
    ) {
    }

    /**
     * @param array<string, string>                 $strings  the editor's copy, by key
     * @param array<string, mixed>                  $extra    merged in (endpoints, rte, …)
     * @return array<string, mixed>
     */
    public function build(array $strings = [], array $extra = []): array
    {
        $strings = self::wording($strings, Where::design($this->tokens));
        $grid = $this->tokens?->grid();
        if ($grid !== null) {
            // Content patterns' narrowest slot (TreeValidator's live pass sets minSlot).
            $trees = new TreeValidator($this->set, $this->settings->maxDepth, $this->tokens);
            foreach ($this->set->patterns() as $p) {
                if ($p->root === 'content') {
                    $trees->pattern($p);
                }
            }
        }
        $sections = [];
        foreach ($this->set->sections() as $s) {
            $sections[] = $this->part($s) + [
                'presets' => $s->presets,
                'content' => $s->content,
                'tree' => $s->content === 'fixed' ? $s->tree : null,
                'allowed' => $this->settings->allowsSection($s->name),
            ] + array_filter([
                // B9: what the schematic draws for a shell with starting layouts (a blank one's is its preset).
                'shape' => $s->tree === null || $s->tree === [] ? null : self::shape($s->tree, 'layouts'),
            ], fn ($v) => $v !== null);
        }
        $components = [];
        foreach ($this->set->components() as $c) {
            $components[] = $this->part($c) + ['allowed' => $this->settings->allowsComponent($c->name)] + array_filter([
                'accepts' => $c->accepts,
                'min' => $c->isContainer() ? $c->minChildren : null,
                'max' => $c->maxChildren,
                'minSpan' => $c->effectiveMinSpan((int) ($grid['minSpan'] ?? 1)),
                // B6a: Plan and the inspector say "Shown as List here" where it applies.
                'narrowLayout' => $c->narrowLayout,
                'query' => $this->query($c),
            ], fn ($v) => $v !== null);
        }
        $labels = [];
        foreach ((array) ($grid['presets'] ?? []) as $preset) {
            $labels[(string) $preset['name']] = (string) ($preset['label'] ?? $preset['name']);
        }
        $patterns = [];
        foreach ($this->set->patterns() as $p) {
            $patterns[] = self::entry($p, $this->settings, $this->set, $labels, $this->thumbnails);
        }

        // Before the schemes list (whose picker call is the last one made).
        $variantGroups = $this->variantGroups();

        return [
            'v' => 1,
            'settings' => [
                'sections' => $this->settings->sections,
                'patterns' => $this->settings->patterns,
                'openSections' => $this->settings->openSections,
                'defaultSection' => $this->settings->defaultSection,
                'maxDepth' => $this->settings->maxDepth,
                // B4: what a column divider snaps to ("presets", or "any" whole grid column with ⌥).
                'dividers' => $this->settings->dividers,
                // B5: editors may detach a locked or structured copy (the field's setting).
                'allowDetach' => $this->settings->allowDetach,
                // B5: what EE's Save does with the page's problems (SavePolicy: refuse, drafts or
                // warn); Service\Editor makes it "warn" when the site's config forces it.
                'problems' => $this->settings->problems,
                // B7: allowed components and layout presets (null: all; layouts [] is single-column
                // mode: one one-column layout per section, no grid controls).
                'components' => $this->settings->components,
                'layouts' => $this->settings->layouts,
                'singleColumn' => $this->settings->singleColumn(),
                // B9: the most of a component or shell per page (name => max), and the most sections.
                'limits' => (object) $this->settings->limits,
                'maxSections' => $this->settings->maxSections,
            ],
            // B7: the site's short name (the Library remembers collapsed groups per site and field).
            'site' => $this->set->site,
            // B7: the Library's groups in order ("Other", for parts without one, goes last).
            'groups' => LibraryGroups::order($this->set),
            // B7: the site's own icons the parts use, cleaned (_sections/icons/; icons.js registers them).
            'icons' => (object) $this->icons(),
            'grid' => $grid === null ? null : [
                'columns' => (int) $grid['columns'],
                'minSpan' => (int) ($grid['minSpan'] ?? 1),
                'breakpoints' => (object) array_map(fn ($b) => self::px((string) ($b['value'] ?? '')), (array) ($grid['breakpoints'] ?? [])),
                // B4.6: the canvas's grid overlay draws columns, gutters and container edges (px).
                'gutter' => self::px((string) ($grid['gutter']['value'] ?? '')),
                'containers' => (object) array_map(fn ($c) => self::px((string) ($c['value'] ?? '')), (array) ($grid['containers'] ?? [])),
                'presets' => array_map(fn ($p) => ['name' => $p['name'], 'label' => $p['label'], 'spans' => $p['spans'], 'stackBelow' => $p['stackBelow'], 'tablet' => $p['tablet'], 'minSlot' => $p['minSlot']], (array) ($grid['presets'] ?? [])),
            ],
            'sections' => $sections,
            'components' => $components,
            'patterns' => $patterns,
            'schemes' => $this->schemes(),
            'variants' => $this->variants(),
            'variantGroups' => $variantGroups,
            // M3: the build's motion presets (Integration API 7), for Plan's chips and labels;
            // null below API 7 (no motion controls anywhere).
            'motion' => $this->motionPresets(),
            'pickers' => $this->pickers,
            'choiceSets' => $this->choices,
            // 1.3.0: tokens the file hides from editors, in a token control's groups. Pickers
            // never offer them; a node that already uses one still shows its name.
            'hiddenTokens' => array_values($this->hidden),
            'files' => $this->files,
            'strings' => $strings,
        ] + $extra;
    }

    /** A breakpoint's width in CSS pixels ("640px", "40rem", "40em"); 0 when it can't tell. */
    private static function px(string $value): float
    {
        if (preg_match('/^\s*([\d.]+)\s*(px|rem|em)?\s*$/', $value, $m) !== 1) {
            return 0.0;
        }

        return (float) $m[1] * (($m[2] ?? 'px') === 'px' || ($m[2] ?? '') === '' ? 1 : 16);
    }

    /**
     * A pattern as the editor sees it (B5: every pattern, so a copy of one the field doesn't offer
     * still shows its lock; `allowed` says whether the Library offers it; `source` file or db).
     * No tree: the server makes inserts.
     *
     * @return array<string, mixed>
     */
    public static function entry(Pattern $p, FieldSettings $settings, ?PartSet $set = null, array $labels = [], ?Thumbnails $thumbnails = null): array
    {
        // B7: a pattern holding a component or layout the field doesn't allow is listed greyed
        // out, with why; the insert endpoint refuses it. B9: so is one holding more of a part (or
        // more sections) than the field allows on a page.
        $blocked = Restrictions::patternReason($settings, $p, $set, $labels) ?? Limits::patternReason($settings, $p, $set);

        return array_filter([
            'name' => $p->name,
            'label' => $p->label,
            'description' => $p->description,
            'icon' => $p->icon,
            'version' => $p->version,
            'lock' => $p->lock,
            'root' => $p->root,
            'editable' => $p->editable,
            'minSlot' => $p->minSlot,
            // What a content pattern's top-level items are, so the Library can tell a pattern
            // that starts with a layout (needs layout depth) from one that's a component.
            'items' => $p->root === 'content' ? array_values(array_map(fn ($i) => is_array($i) && isset($i['preset']) ? 'layout' : 'component', $p->tree)) : null,
            'sections' => $p->root === 'section' ? array_values(array_map(fn ($s) => is_array($s) ? (string) ($s['section'] ?? '') : '', $p->tree)) : null,
            'source' => $p->source,
            'group' => $p->group,
            'blocked' => $blocked,
            // B9: its Library thumbnail ({url, w, h}), and what the schematic draws when it has none.
            'thumb' => $thumbnails?->of($p->thumbnail),
            'shape' => self::shape($p->tree, $p->root),
            // B9: how many of the field's limited parts (and sections) it would add.
            'holds' => $settings->limitsAnything() ? (Limits::holds($settings, $p) ?: null) : null,
        ], fn ($v) => $v !== null && $v !== []) + ['allowed' => $p->root !== 'section' || $settings->allowsPattern($p->name)];
    }

    /**
     * B9: a tree with only what the Library's schematic draws (components/src/builder/schematic.js):
     * sections by shell, layouts' presets (and custom spans) and columns, components' types and
     * children. $root "section" (a list of sections), "content" (a column's items) or "layouts" (a
     * shell's starting layouts).
     *
     * @param list<mixed> $tree
     * @return list<mixed>
     */
    public static function shape(array $tree, string $root): array
    {
        $item = function (mixed $n) use (&$item): ?array {
            if (PageTree::isLayout($n)) {
                $out = ['preset' => (string) $n['preset']];
                if (is_array($n['spans'] ?? null)) {
                    $out['spans'] = array_values(array_map('intval', $n['spans']));
                }
                $out['columns'] = array_map(fn ($c) => array_values(array_filter(array_map($item, is_array($c) ? $c : []))), array_values((array) ($n['columns'] ?? [])));

                return $out;
            }
            if (PageTree::isComponent($n)) {
                $kids = array_values(array_filter(array_map($item, (array) ($n['children'] ?? []))));

                return ['type' => (string) $n['type']] + ($kids === [] ? [] : ['children' => $kids]);
            }

            return null;
        };
        $out = [];
        foreach ($tree as $n) {
            if ($root === 'section') {
                if (is_array($n) && array_key_exists('section', $n)) {
                    $out[] = ['section' => (string) $n['section'], 'layouts' => array_values(array_filter(array_map($item, (array) ($n['layouts'] ?? []))))];
                }
            } elseif (($x = $item($n)) !== null) {
                $out[] = $x;
            }
        }

        return $out;
    }

    /** B7: the site icons (icons/<name>.svg) the parts' "icon" keys name. @return array<string, array<string, mixed>> */
    private function icons(): array
    {
        $out = [];
        foreach ($this->set->parts as $part) {
            $icon = $part->icon === null ? null : $this->set->icon($part->icon);
            if ($icon !== null) {
                $out[$icon->name] = $icon->toArray();
            }
        }
        ksort($out, SORT_STRING);

        return $out;
    }

    /** One pattern's entry with its fit worked out against the live build (a content pattern's minSlot). @return array<string, mixed> */
    public static function patternEntry(Pattern $p, FieldSettings $settings, PartSet $set, ?TokenSource $tokens, ?Thumbnails $thumbnails = null): array
    {
        if ($tokens !== null && $tokens->grid() !== null && $p->root === 'content' && $p->minSlot === null) {
            (new TreeValidator($set, $settings->maxDepth, $tokens))->pattern($p);
        }

        $labels = [];
        foreach ((array) ($tokens?->grid()['presets'] ?? []) as $preset) {
            $labels[(string) $preset['name']] = (string) ($preset['label'] ?? $preset['name']);
        }

        return self::entry($p, $settings, $set, $labels, $thumbnails);
    }

    /** @return array<string, mixed> */
    private function part(Part $part): array
    {
        return [
            'name' => $part->name,
            'label' => $part->label,
            'description' => $part->description,
            'icon' => $part->icon,
            'fields' => array_map(fn (Field $f) => $this->field($f, $part), $part->fields),
            // M3: motion controls only with Integration API 7 (Tokens 1.5); below it they're hidden.
            'appearance' => array_values(array_filter(array_map(fn (Control $c) => $this->control($c), $part->controls))),
        ] + ($part->preview === Part::PREVIEW_RELOAD ? ['preview' => Part::PREVIEW_RELOAD] : []) + ($part->group === null ? [] : ['group' => $part->group])
            // B9: its Library thumbnail, when it has one and the file is there.
            + (($thumb = $this->thumbnails?->of($part->thumbnail)) === null ? [] : ['thumb' => $thumb]);
    }

    /** @return array<string, mixed> */
    private function field(Field $f, ?Part $part = null): array
    {
        $out = ['name' => $f->name, 'label' => $f->label, 'type' => $f->type] + array_filter([
            'required' => $f->required ?: null,
            // B3: edited in place on the live canvas (the partial marks it with data-vfb-field).
            'inline' => $f->inline ?: null,
            'default' => $f->default,
            'instructions' => $f->instructions === '' ? null : $f->instructions,
            // B6a: shown only when a sibling select or toggle has a value ({field, in} or {field, not}).
            'showWhen' => $f->showWhen,
        ], fn ($v) => $v !== null);
        foreach (['maxLength', 'rows', 'placeholder', 'min', 'max', 'step', 'toolbar'] as $k) {
            if (isset($f->options[$k])) {
                $out[$k] = $f->options[$k];
            }
        }
        if ($f->type === 'select') {
            $out['options'] = array_values(array_map(fn ($o) => ['value' => (string) $o['value'], 'label' => (string) ($o['label'] ?? $o['value'])], (array) ($f->options['options'] ?? [])));
        }
        if ($f->type === 'entries') {
            // B5.5: the entry picker's limits (the entries endpoint applies them; these say them).
            $out['channels'] = array_map(fn (string $c) => ['name' => $c, 'label' => $this->env->channelLabel($c)], Picks::channels($f));
            $out['status'] = Picks::statuses($f);
            $out['min'] = (int) ($f->options['min'] ?? 0);
            $out['max'] = Picks::max($f);
        }
        if ($f->type === 'image') {
            $dirs = $f->options['directories'] ?? 'all';
            $key = is_scalar($dirs) ? (string) $dirs : 'all';
            if (! array_key_exists($key, $this->files)) {
                $link = $this->env->fileLink(ctype_digit($key) ? (int) $key : $key);
                if ($link !== null) {
                    $this->files[$key] = $link;
                }
            }
            $out['directories'] = $key;
            // B6a: the partial outputs this field's alt text ({vfb:field:<name>:alt}), so the
            // publish check asks for it. A part with its own alt text field doesn't.
            $out['alt'] = $part !== null && in_array($f->name, $part->altFields, true);
        }

        return $out;
    }

    /**
     * S2: without Tokens, each string with a "<key>_design" twin (the Library's Design tab, "All
     * design values") takes its twin's words; the twins themselves aren't sent.
     *
     * @param array<string, string> $strings
     * @return array<string, string>
     */
    public static function wording(array $strings, bool $design): array
    {
        $out = [];
        foreach ($strings as $key => $value) {
            if (str_ends_with((string) $key, '_design')) {
                continue;
            }
            $out[$key] = $design && isset($strings[$key . '_design']) ? $strings[$key . '_design'] : $value;
        }

        return $out;
    }

    /** @return array<string, mixed>|null null for a motion control below Integration API 7 */
    private function control(Control $c): ?array
    {
        $out = ['name' => $c->name, 'kind' => $c->kind, 'label' => $c->label, 'default' => $c->default];
        if ($c->kind === Control::CONTAINER) {
            return $out + ['allowed' => $c->allowed];
        }
        if ($c->isMotion()) {
            return $this->motionControl($c, $out);
        }
        $settings = match ($c->kind) {
            Control::LOOK => ['mode' => 'scheme', 'allowed_schemes' => $c->schemes ?? [], 'default' => $c->default === 'inherit' ? '' : 'scheme:' . $c->default, 'display' => 'cards'],
            Control::VARIANT => ['mode' => 'variant', 'component' => $c->variantGroup(), 'default' => $c->default, 'display' => 'cards'],
            default => ['mode' => 'token', 'groups' => $c->tokenGroups(), 'types' => $c->type === null ? [] : [$c->type], 'default' => $c->default, 'display' => $c->type === 'color' ? 'swatches' : ''],
        };
        $settings = array_filter($settings, fn ($v) => $v !== '');
        $key = $this->pickerKey($settings, $c->label);
        if ($key !== null && $c->builtin) {
            // Space above / below: no value is "Standard" (the site's own spacing), not a default token.
            $builtin = $key . '-std';
            $this->pickers[$builtin] ??= array_replace_recursive($this->pickers[$key], ['messages' => [
                'default' => 'Standard: the site’s usual spacing.',
                'state' => 'Standard: the site’s usual spacing.',
                'reset' => 'Use standard spacing',
            ]]);
            $key = $builtin;
            $out['builtin'] = true;
        }
        if ($key !== null) {
            $out['picker'] = $key;
        }
        if ($c->kind === Control::TOKEN) {
            // B4.5: the Library's Tokens group lists each group a control uses; a token drop
            // matches a control by its group (and type).
            $out['group'] = (string) $c->group;
            if (count($c->tokenGroups()) > 1) {
                $out['groups'] = $c->tokenGroups();
            }
            if ($c->type !== null) {
                $out['type'] = $c->type;
            }
            $this->hiddenIn($c);
        }
        if ($c->kind === Control::LOOK) {
            $out['schemes'] = $c->schemes;
        }
        if ($c->kind === Control::VARIANT) {
            $out['group'] = $c->variantGroup();
        }

        return $out;
    }

    /**
     * M3: an entrance, interaction or stagger control: hidden (null) below Integration API 7.
     * Entrances and interactions get Tokens' Motion picker (named cards that play on hover), with
     * only the presets the control offers; a section's entrance also has `layoutPicker`, the same
     * presets with no default, for its layouts. Stagger's default is true or false.
     *
     * @param array<string, mixed> $out
     * @return array<string, mixed>|null
     */
    private function motionControl(Control $c, array $out): ?array
    {
        $presets = MotionPresets::of($this->tokens);
        if ($presets === null) {
            return null;
        }
        if ($c->kind === Control::STAGGER) {
            return ['default' => $c->default !== ''] + $out;
        }
        $kind = MotionPresets::KINDS[$c->kind];
        $offered = array_values(array_filter(array_keys(array_filter($presets, fn ($p) => $p['kind'] === $kind)), fn ($n) => $c->offers((string) $n)));
        $out['allowed'] = $offered;
        $key = $this->motionPicker($kind, $c->default, $c->motions, $c->label);
        if ($key !== null) {
            $out['picker'] = $key;
        }
        if ($c->kind === Control::ENTRANCE) {
            $layout = $this->motionPicker($kind, Control::NONE, $c->motions, $c->label);
            if ($layout !== null) {
                $out['layoutPicker'] = $layout;
            }
        }

        return $out;
    }

    /** M3: a Motion picker's key: Tokens' payload for one kind, its choices only the presets offered. @param list<string>|null $motions */
    private function motionPicker(string $kind, string $default, ?array $motions, string $label): ?string
    {
        $settings = ['mode' => 'motion', 'motion_kind' => $kind, 'default' => $default === Control::NONE ? '' : 'motion:' . $default, 'display' => 'cards'];
        $key = substr(md5((string) json_encode([$settings, $motions])), 0, 10);
        if (! array_key_exists($key, $this->pickers)) {
            $payload = $this->env->picker(array_filter($settings, fn ($v) => $v !== ''), $label);
            if ($payload === null) {
                return null;
            }
            $choices = array_values(array_filter((array) ($payload['choices'] ?? []), fn ($ch) => $motions === null || in_array(MotionPresets::name($ch['ref'] ?? null), $motions, true)));
            $set = substr(md5((string) json_encode($choices)), 0, 10);
            $this->choices[$set] ??= $choices;
            unset($payload['choices']);
            $this->pickers[$key] = $payload + ['choiceSet' => $set];
        }

        return $key;
    }

    /**
     * The key of the picker payload for these settings (made once per distinct settings), or
     * null when Tokens can't make one.
     *
     * @param array<string, mixed> $settings
     */
    private function pickerKey(array $settings, string $label): ?string
    {
        $key = substr(md5((string) json_encode($settings)), 0, 10);
        if (! array_key_exists($key, $this->pickers)) {
            $payload = $this->env->picker($settings, $label);
            if ($payload === null) {
                return null;
            }
            // Pickers that differ only by their default share one list of choices.
            $choices = (array) ($payload['choices'] ?? []);
            $set = substr(md5((string) json_encode($choices)), 0, 10);
            $this->choices[$set] ??= $choices;
            unset($payload['choices']);
            $this->pickers[$key] = $payload + ['choiceSet' => $set];
        }

        return $key;
    }

    /**
     * B4.5: every variant group, for the Library's Tokens group: {group, key, label, picker} (the
     * picker's choices carry each variant's preview).
     *
     * @return list<array<string, mixed>>
     */
    private function variantGroups(): array
    {
        $out = [];
        foreach ($this->tokens?->variants() ?? [] as $g) {
            $group = (string) ($g['group'] ?? '');
            if ($group === '') {
                continue;
            }
            $key = $this->pickerKey(['mode' => 'variant', 'component' => $group, 'display' => 'cards'], (string) ($g['label'] ?? $group));
            $out[] = ['group' => $group, 'key' => (string) ($g['key'] ?? $group), 'label' => (string) ($g['label'] ?? $group)] + ($key === null ? [] : ['picker' => $key]);
        }

        return $out;
    }

    /** @return array<string, mixed>|null */
    private function query(Component $c): ?array
    {
        $q = $c->query;
        if ($q === null) {
            return null;
        }
        $controls = [];
        foreach ($q->controls as $name => $control) {
            if ($control['type'] === 'limit') {
                $controls[] = ['name' => (string) $name, 'type' => 'limit', 'label' => (string) ($control['label'] ?? $name), 'max' => $q->maxLimit, 'default' => $q->limit];
            } else {
                $controls[] = ['name' => (string) $name, 'type' => 'category', 'label' => (string) ($control['label'] ?? $name), 'multiple' => (bool) ($control['multiple'] ?? false), 'choices' => $this->env->categories($control['group'] ?? '')];
            }
        }

        return [
            'channels' => array_map(fn ($ch) => $this->env->channelLabel($ch), $q->channels),
            'orderBy' => $q->orderBy,
            'sort' => $q->sort,
            'limit' => $q->limit,
            'maxLimit' => $q->maxLimit,
            'controls' => $controls,
            // B6a: the inspector says what the site shows when nothing matches.
            'hideHeadingWhenEmpty' => $q->hideHeadingWhenEmpty,
        ];
    }

    /** Scheme names and labels with the swatch the scheme picker draws (surface, text, action). @return list<array<string, mixed>> */
    private function schemes(): array
    {
        $payload = $this->env->picker(['mode' => 'scheme', 'display' => 'cards'], 'Look');
        $out = [];
        foreach ((array) ($payload['choices'] ?? []) as $c) {
            $p = (array) ($c['preview'] ?? []);
            $out[] = ['ref' => (string) $c['ref'], 'label' => (string) $c['label'], 'surface' => $p['surface'] ?? null, 'text' => $p['text'] ?? null, 'action' => $p['action'] ?? null];
        }

        return $out;
    }

    /** The hidden tokens in a token control's groups (Integration API 4; none before). */
    private function hiddenIn(Control $c): void
    {
        foreach ($c->tokenGroups() as $group) {
            foreach ($this->tokens?->tokens($group, $c->type) ?? [] as $t) {
                if (empty($t['hidden']) || isset($this->hidden[(string) $t['path']])) {
                    continue;
                }
                $value = $t['value'] ?? null;
                $this->hidden[(string) $t['path']] = [
                    'ref' => (string) $t['path'],
                    'label' => (string) $t['label'],
                    'hidden' => true,
                    'preview' => ($t['type'] ?? null) === 'color' ? ['kind' => 'color', 'value' => $value] : ['kind' => 'text', 'value' => is_string($value) ? $value : null],
                ];
            }
        }
    }

    /** M3: {name, ref, kind, label, moves} per preset, or null below Integration API 7. @return list<array<string, mixed>>|null */
    private function motionPresets(): ?array
    {
        $presets = MotionPresets::of($this->tokens);

        return $presets === null ? null : array_values(array_map(fn ($p) => [
            'name' => (string) $p['name'],
            'ref' => (string) ($p['ref'] ?? 'motion:' . $p['name']),
            'kind' => (string) $p['kind'],
            'label' => (string) ($p['label'] ?? $p['name']),
            'moves' => (bool) ($p['moves'] ?? false),
        ], $presets));
    }

    /** Variant labels by reference ("button:outline" => "Outline"). @return array<string, string> */
    private function variants(): array
    {
        $out = [];
        foreach ($this->tokens?->variants() ?? [] as $g) {
            foreach ((array) ($g['variants'] ?? []) as $v) {
                $out[(string) $v['ref']] = (string) $v['label'];
            }
        }

        return $out;
    }
}
