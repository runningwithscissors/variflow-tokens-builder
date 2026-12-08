<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Editor;

use BisonDigital\VariflowBuilder\Library\Design\DesignFile;
use BisonDigital\VariflowBuilder\Library\Tokens\DesignTokens;

/**
 * S1: <vf-picker> payloads from the design file, for a site without Variflow Tokens. The same
 * contract as Tokens' PickerPayload (platform/src/Field/PickerPayload.php) for the settings the
 * editor asks for (EditorData::control()): token, scheme, variant and (D1) motion modes. The editor
 * sets each control's value itself, so there's no `value`.
 */
final class DesignPickers
{
    public function __construct(private readonly DesignFile $design)
    {
    }

    /**
     * @param array<string, mixed> $settings mode, groups, types, allowed_schemes, component, default, display
     * @return array<string, mixed>|null
     */
    public function payload(array $settings, string $label): ?array
    {
        $mode = (string) ($settings['mode'] ?? 'token');
        $choices = match ($mode) {
            'scheme' => $this->schemes((array) ($settings['allowed_schemes'] ?? [])),
            'variant' => $this->variants((string) ($settings['component'] ?? '')),
            'token' => $this->tokens((array) ($settings['groups'] ?? []), (array) ($settings['types'] ?? [])),
            'motion' => $this->motion((string) ($settings['motion_kind'] ?? '')),
            default => null,
        };
        if ($choices === null) {
            return null;
        }
        $display = (string) ($settings['display'] ?? '');
        if (! in_array($display, ['cards', 'swatches', 'dropdown', 'list'], true) || ($mode === 'motion' && $display === 'swatches')) {
            $display = $mode === 'token' ? 'swatches' : 'cards';
        }
        $default = null;
        $defaultRef = (string) ($settings['default'] ?? '');
        foreach ($choices as $c) {
            if ($c['ref'] === $defaultRef) {
                $default = ['ref' => $c['ref'], 'label' => $c['label']];
            }
        }
        $usingDefault = $default === null ? null : sprintf('Using the default: %s.', $default['label']);

        return [
            'mode' => $mode,
            'display' => $display,
            'compact' => false,
            'readOnly' => false,
            'built' => true,
            'state' => 'default',
            'effective' => $default['ref'] ?? '',
            'default' => $default,
            'replacement' => null,
            'choices' => $choices,
            'messages' => [
                'state' => $usingDefault,
                'fix' => null,
                'default' => $usingDefault,
                'reset' => $default === null ? 'Clear' : sprintf('Use the default (%s)', $default['label']),
            ],
        ] + $this->groups($choices);
    }

    /** @param list<string> $allowed @return list<array<string, mixed>> */
    private function schemes(array $allowed): array
    {
        $out = [];
        foreach ($this->design->schemes as $name => $s) {
            if ($allowed !== [] && ! in_array($name, $allowed, true)) {
                continue;
            }
            $out[] = ['ref' => 'scheme:' . $name, 'label' => $s['label'], 'hint' => $s['description'], 'deprecated' => false, 'replacement' => null, 'preview' => ['kind' => 'scheme'] + $s['preview']];
        }

        return $out;
    }

    /**
     * D1: motion presets of a kind ('' = both) as Tokens' ChoiceSet::motionChoice() makes them,
     * or null when the design file has none (the editor then hides motion controls).
     *
     * @return list<array<string, mixed>>|null
     */
    private function motion(string $kind): ?array
    {
        $rows = (new DesignTokens($this->design))->motion();
        if ($rows === null) {
            return null;
        }
        $out = [];
        foreach ($rows as $row) {
            if ($kind === '' || $row['kind'] === $kind) {
                $out[] = ['ref' => $row['ref'], 'label' => $row['label'], 'hint' => $row['description'], 'deprecated' => false, 'replacement' => null, 'preview' => ['kind' => 'motion'] + $row['preview']];
            }
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    private function variants(string $component): array
    {
        $key = str_starts_with($component, 'component.') ? substr($component, 10) : $component;
        foreach ($this->design->variants as $g) {
            if ($g['key'] !== $key) {
                continue;
            }
            $out = [];
            foreach ($g['variants'] as $v) {
                $out[] = ['ref' => $v['ref'], 'label' => $v['label'], 'hint' => $v['description'], 'deprecated' => false, 'replacement' => null, 'preview' => ['kind' => 'variant', 'surface' => null, 'fill' => null, 'text' => null, 'border' => null, 'shadow' => null]];
            }

            return $out;
        }

        return [];
    }

    /**
     * Tokens in any of $groups (all when none), of $types (any when none), in the file's order;
     * hidden ones left out, as Tokens' pickers do. Deprecated ones stay out of new choices too.
     *
     * @param list<string> $groups
     * @param list<string> $types
     * @return list<array<string, mixed>>
     */
    private function tokens(array $groups, array $types): array
    {
        $out = [];
        foreach ($this->design->tokens as $t) {
            if (! empty($t['hidden']) || $t['deprecated'] || ($types !== [] && ! in_array($t['type'], $types, true))) {
                continue;
            }
            if ($groups !== [] && array_filter($groups, fn ($g) => str_starts_with($t['path'], rtrim((string) $g, '.') . '.')) === []) {
                continue;
            }
            $out[] = ['ref' => $t['path'], 'label' => $t['label'], 'deprecated' => false, 'replacement' => null, 'preview' => self::preview($t)];
        }

        return $out;
    }

    /**
     * What the picker draws: a colour swatch (the value when the CP can draw it, or the token's
     * `preview`; else an empty one), a literal length, else the value as text.
     *
     * @param array<string, mixed> $t
     * @return array<string, mixed>
     */
    private static function preview(array $t): array
    {
        $value = (string) $t['value'];

        return match (true) {
            // A colour the CP can't draw (a site variable) is an empty swatch, never its var() as text.
            $t['type'] === 'color' => ['kind' => 'color', 'value' => $t['preview'] ?? null],
            $t['type'] === 'dimension' && preg_match('/^-?\d*\.?\d+(px|rem|em|%|vw|vh|ch)?$/', $value) === 1 => ['kind' => 'dimension', 'value' => $value, 'shape' => preg_match('/(^|\.)radius(\.|$)/', (string) $t['path']) === 1 ? 'radius' : 'length'],
            // A site variable means nothing in the CP: show the label alone, not "var(--…".
            default => ['kind' => 'text', 'value' => str_contains($value, 'var(') ? null : $value],
        };
    }

    /**
     * Headings for a long list: each group's label, as Tokens' `groups` (path => {label, description}).
     *
     * @param list<array<string, mixed>> $choices
     * @return array<string, mixed>
     */
    private function groups(array $choices): array
    {
        $out = [];
        foreach ($this->design->groups as $path => $label) {
            foreach ($choices as $c) {
                if (str_starts_with((string) $c['ref'], $path . '.')) {
                    $out[$path] = ['label' => $label, 'description' => null];
                    break;
                }
            }
        }

        return count($out) < 2 ? [] : ['groups' => $out];
    }
}
