<?php

namespace BisonDigital\VariflowBuilder\Craft\fields;

use BisonDigital\VariflowBuilder\Craft\services\Editor;
use BisonDigital\VariflowBuilder\Library\Editor\LibraryGroups;
use BisonDigital\VariflowBuilder\Library\Page\FieldSettings;
use BisonDigital\VariflowBuilder\Library\Page\Limits;
use BisonDigital\VariflowBuilder\Library\Page\LimitsForm;
use BisonDigital\VariflowBuilder\Library\Page\Restrictions;
use BisonDigital\VariflowBuilder\Library\Page\SavePolicy;
use BisonDigital\VariflowBuilder\Library\Parts\PartSet;
use craft\helpers\Cp;
use craft\helpers\Html;

/**
 * The Builder field's settings form on Craft, as EE's (ft.variflow_builder.php display_settings,
 * postedSettings, validate_settings), with EE's copy: section shells, components (by Library
 * group) and their per-page limits, layouts (Any / Only these / None), section patterns, open
 * sections, the default section, depth, column dividers, detaching, and saving with problems.
 *
 * Everything posts under builder[…] with EE's vfb_* names; posted() turns a post into the stored
 * settings, problems() lists what the form refuses.
 */
final class SettingsForm
{
    /**
     * @param list<array<string, mixed>> $presets the grid's layout presets
     * @param array<string, mixed>|null  $typed   the post being shown again (limits as typed)
     */
    public static function html(FieldSettings $s, ?PartSet $set, array $presets, ?array $typed = null): string
    {
        $t = Editor::lang(...);
        if ($set === null) {
            return Html::tag('p', $t('variflow_builder_no_parts'), ['class' => 'warning']) . self::common($s, [], $t);
        }
        $limit = static function (string $key, string $label) use ($s, $typed, $t): string {
            $value = $typed !== null ? (string) ($typed['vfb_limit'][$key] ?? '') : (string) ($s->limitOf($key) ?? '');

            return Html::tag('span', Html::label($t('variflow_builder_limit_at_most'), null, ['class' => 'light'])
                . ' ' . Html::input('number', 'builder[vfb_limit][' . $key . ']', $value, ['min' => 1, 'max' => FieldSettings::LIMIT_MAX, 'step' => 1, 'class' => 'text', 'style' => 'width:5em', 'aria-label' => $label . ': ' . $t('variflow_builder_limit_at_most')])
                . ' ' . Html::tag('span', $t('variflow_builder_limit_per_page'), ['class' => 'light']), ['style' => 'margin-left:auto;display:inline-flex;gap:4px;align-items:center']);
        };
        $row = static fn (string $name, string $value, string $label, bool $on, string $extra = '', bool $disabled = false, string $why = ''): string => Html::tag('div',
            Html::tag('label', Html::checkbox('builder[' . $name . '][]', $on, ['value' => $value, 'disabled' => $disabled]) . ' ' . Html::encode($label) . ($why !== '' ? ' ' . Html::tag('span', Html::encode($why), ['class' => 'light']) : ''), ['style' => 'display:inline-flex;gap:6px;align-items:center']) . $extra,
            ['style' => 'display:flex;gap:12px;align-items:center;padding:2px 0;max-width:640px']);

        // Section shells, with their limits and the page's most sections.
        $shells = '';
        foreach ($set->sections() as $part) {
            $shells .= $row('vfb_sections', $part->name, $part->label, $s->allowsSection($part->name), $limit('section:' . $part->name, $part->label));
        }
        $max = $typed !== null ? (string) ($typed['vfb_max_sections'] ?? '') : (string) ($s->maxSections ?? '');
        $shells .= Html::tag('p', Html::label($t('variflow_builder_max_sections'), 'vfb-max-sections', ['style' => 'font-weight:600'])
            . ' ' . Html::input('number', 'builder[vfb_max_sections]', $max, ['id' => 'vfb-max-sections', 'min' => 1, 'max' => FieldSettings::LIMIT_MAX, 'class' => 'text', 'style' => 'width:5em'])
            . Html::tag('div', $t('variflow_builder_max_sections_hint'), ['class' => 'light']), ['style' => 'margin-top:10px']);

        // Components, by Library group.
        $components = Html::hiddenInput('builder[vfb_components_form]', '1');
        foreach (LibraryGroups::grouped($set, $set->components()) as $group => $names) {
            $items = '';
            foreach ($names as $name) {
                $part = $set->component($name);
                if ($part !== null) {
                    $items .= $row('vfb_components', $part->name, $part->label, $s->allowsComponent($part->name), $limit('component:' . $part->name, $part->label));
                }
            }
            $components .= Html::tag('fieldset', Html::tag('legend', Html::encode($group === LibraryGroups::OTHER ? $t('variflow_builder_group_other') : $group), ['style' => 'font-weight:600']) . $items, ['style' => 'border:0;padding:0;margin:0 0 10px']);
        }

        // Layouts: Any, Only these (the presets ticked), None.
        $mode = $s->layouts === null ? 'any' : ($s->layouts === [] ? 'none' : 'only');
        $labels = [];
        $presetRows = '';
        foreach ($presets as $p) {
            $name = (string) ($p['name'] ?? '');
            $labels[$name] = (string) ($p['label'] ?? $name);
            $presetRows .= $row('vfb_layouts', $name, $labels[$name], $s->layouts !== null && in_array($name, $s->layouts, true));
        }
        $layouts = self::radioGroup([
            'name' => 'builder[vfb_layouts_mode]',
            'value' => $mode,
            'options' => [['value' => 'any', 'label' => $t('variflow_builder_layouts_any')], ['value' => 'only', 'label' => $t('variflow_builder_layouts_only')], ['value' => 'none', 'label' => $t('variflow_builder_layouts_none')]],
        ]) . Html::tag('fieldset', Html::tag('legend', $t('variflow_builder_layouts_presets'), ['class' => 'light']) . $presetRows, ['style' => 'border:0;padding:0;margin:0 0 8px 24px']);

        // Section patterns: those that hold what the field doesn't allow can't be ticked.
        $patterns = Html::hiddenInput('builder[vfb_patterns_form]', '1');
        foreach ($set->patterns() as $p) {
            if ($p->root !== 'section') {
                continue;
            }
            $why = Restrictions::patternReason($s, $p, $set, $labels) ?? Limits::patternReason($s, $p, $set);
            $patterns .= $row('vfb_patterns', $p->name, $p->label, $why === null && $s->allowsPattern($p->name), '', $why !== null, $why ?? '');
        }

        $sections = ['' => $t('variflow_builder_none')];
        foreach ($set->sections() as $part) {
            $sections[$part->name] = $part->label;
        }

        return self::field($t('variflow_builder_allowed_sections'), $t('variflow_builder_allowed_sections_desc'), $shells)
            . self::field($t('variflow_builder_allowed_components'), $t('variflow_builder_allowed_components_desc'), $components)
            . self::field($t('variflow_builder_allowed_layouts'), $t('variflow_builder_allowed_layouts_desc'), $layouts)
            . self::field($t('variflow_builder_allowed_patterns'), $t('variflow_builder_allowed_patterns_desc'), $patterns)
            . self::common($s, $sections, $t);
    }

    /** The settings that don't need the parts. @param array<string, string> $sections */
    private static function common(FieldSettings $s, array $sections, \Closure $t): string
    {
        $html = Cp::lightswitchFieldHtml(['label' => $t('variflow_builder_open_sections'), 'instructions' => $t('variflow_builder_open_sections_desc'), 'name' => 'builder[vfb_open_sections]', 'on' => $s->openSections]);
        if ($sections !== []) {
            $html .= Cp::selectFieldHtml(['label' => $t('variflow_builder_default_section'), 'instructions' => $t('variflow_builder_default_section_desc'), 'name' => 'builder[vfb_default_section]', 'value' => $s->defaultSection ?? '', 'options' => $sections]);
        }
        $depths = range(1, FieldSettings::MAX_DEPTH);

        return $html
            . Cp::selectFieldHtml(['label' => $t('variflow_builder_max_depth'), 'instructions' => $t('variflow_builder_max_depth_desc'), 'name' => 'builder[vfb_max_depth]', 'value' => (string) $s->maxDepth, 'options' => array_combine($depths, $depths)])
            . self::radioGroup(['label' => $t('variflow_builder_dividers'), 'instructions' => $t('variflow_builder_dividers_desc'), 'name' => 'builder[vfb_dividers]', 'value' => $s->dividers, 'options' => [['value' => 'presets', 'label' => $t('variflow_builder_dividers_presets')], ['value' => 'any', 'label' => $t('variflow_builder_dividers_any')]]])
            . Cp::lightswitchFieldHtml(['label' => $t('variflow_builder_allow_detach'), 'instructions' => $t('variflow_builder_allow_detach_desc'), 'name' => 'builder[vfb_allow_detach]', 'on' => $s->allowDetach])
            . self::radioGroup(['label' => $t('variflow_builder_problems'), 'instructions' => 'Content problems (a required field empty, a query limit out of range, a component in too narrow a column) can refuse the save, or let it through with a warning. Integrity problems (a part that\'s gone, a token not in the live build) always refuse it.', 'name' => 'builder[vfb_problems]', 'value' => $s->problems, 'options' => [
                ['value' => SavePolicy::REFUSE, 'label' => $t('variflow_builder_problems_refuse')],
                ['value' => SavePolicy::DRAFTS, 'label' => 'Save only while the entry isn\'t live'],
                ['value' => SavePolicy::WARN, 'label' => $t('variflow_builder_problems_warn')],
            ]]);
    }

    /** Craft's radio group with a label and instructions (Cp has no helper for it). @param array<string, mixed> $config */
    private static function radioGroup(array $config): string
    {
        $input = \Craft::$app->getView()->renderTemplate('_includes/forms/radioGroup.twig', ['name' => $config['name'], 'value' => $config['value'], 'options' => $config['options']], \craft\web\View::TEMPLATE_MODE_CP);

        return isset($config['label']) ? Cp::fieldHtml($input, ['label' => $config['label'], 'instructions' => $config['instructions'] ?? null]) : $input;
    }

    private static function field(string $label, string $instructions, string $input): string
    {
        return Cp::fieldHtml($input, ['label' => $label, 'instructions' => $instructions]);
    }

    /** Was this posted by the form (rather than stored settings)? */
    public static function isPost(array $data): bool
    {
        return isset($data['vfb_layouts_mode']);
    }

    /**
     * The form's post as stored settings, as EE's postedSettings(): every shell, component or
     * tickable pattern ticked means "all" (one added later is allowed too); a list shown with
     * nothing ticked is none; layouts from Any / Only these / None; limits from ticked parts' boxes.
     *
     * @param array<string, mixed>       $data
     * @param list<array<string, mixed>> $presets
     * @return array<string, mixed>
     */
    public static function posted(array $data, ?PartSet $set, array $presets, int $depth): array
    {
        if (! self::isPost($data)) {
            return $data;
        }
        $data['vfb_layouts'] = match ((string) $data['vfb_layouts_mode']) {
            'none' => FieldSettings::LAYOUTS_NONE,
            'only' => array_values(array_filter((array) ($data['vfb_layouts'] ?? []), 'is_string')),
            default => 'all',
        };
        $data = LimitsForm::posted($data, $set);
        if ($set !== null) {
            $all = array_map(static fn ($p) => $p->name, $set->components());
            $posted = array_values(array_filter((array) ($data['vfb_components'] ?? []), static fn ($v) => is_string($v) && $v !== ''));
            $data['vfb_components'] = $all !== [] && array_diff($all, $posted) === [] ? 'all' : $posted;
            $all = array_map(static fn ($p) => $p->name, $set->sections());
            $posted = array_values(array_filter((array) ($data['vfb_sections'] ?? []), static fn ($v) => is_string($v) && $v !== ''));
            $data['vfb_sections'] = $all !== [] && array_diff($all, $posted) === [] ? 'all' : $posted;
            $draft = FieldSettings::fromArray($data, $depth);
            $labels = array_column($presets, 'label', 'name');
            $tickable = array_map(static fn ($p) => $p->name, array_filter($set->patterns(), static fn ($p) => $p->root === 'section' && Restrictions::patternReason($draft, $p, $set, $labels) === null && Limits::patternReason($draft, $p, $set) === null));
            $posted = array_values(array_filter((array) ($data['vfb_patterns'] ?? []), static fn ($v) => is_string($v) && $v !== ''));
            $data['vfb_patterns'] = $tickable !== [] && array_diff($tickable, $posted) === [] ? 'all' : $posted;
        }
        unset($data['vfb_layouts_mode'], $data['vfb_components_form'], $data['vfb_patterns_form'], $data['vfb_limit']);

        return $data;
    }

    /**
     * What the form refuses, as EE's validate_settings(): ticked patterns that hold what the field
     * doesn't allow, a default section editors can't make here, "Only these" with nothing ticked,
     * limits that aren't 1–99.
     *
     * @param array<string, mixed>       $data a post (or stored settings)
     * @param list<array<string, mixed>> $presets
     * @return list<string>
     */
    public static function problems(array $data, ?PartSet $set, array $presets, int $depth): array
    {
        $t = Editor::lang(...);
        $out = [];
        $limits = LimitsForm::problems($data, $set, $t('variflow_builder_max_sections'));
        if ($limits !== []) {
            $out[] = sprintf($t('variflow_builder_limits_bad'), implode(' ', $limits));
        }
        if (self::isPost($data) && $data['vfb_layouts_mode'] === 'only' && array_filter((array) ($data['vfb_layouts'] ?? []), static fn ($v) => is_string($v) && $v !== '') === []) {
            $out[] = $t('variflow_builder_layouts_only_none');
        }
        $s = FieldSettings::fromArray(self::posted($data, $set, $presets, $depth), $depth);
        $labels = array_column($presets, 'label', 'name');
        if ($set !== null && $s->patterns !== null) {
            $blocked = [];
            foreach ($set->patterns() as $p) {
                if (in_array($p->name, $s->patterns, true) && ($why = Restrictions::patternReason($s, $p, $set, $labels) ?? Limits::patternReason($s, $p, $set)) !== null) {
                    $blocked[] = $p->label . ': ' . $why;
                }
            }
            if ($blocked !== []) {
                $out[] = sprintf($t('variflow_builder_patterns_blocked'), implode(' ', $blocked));
            }
        }
        $shell = $s->defaultSection === null ? null : $set?->section($s->defaultSection);
        if ($shell !== null && ($why = Restrictions::shellReason($s, $shell, $presets, $labels)) !== null) {
            $out[] = sprintf($t('variflow_builder_default_blocked'), $why);
        }

        return $out;
    }
}
