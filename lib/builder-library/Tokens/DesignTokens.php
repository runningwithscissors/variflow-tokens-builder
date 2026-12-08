<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Tokens;

use BisonDigital\VariflowBuilder\Library\Design\DesignFile;
use BisonDigital\VariflowBuilder\Library\Motion\MotionCompiler;
use BisonDigital\VariflowBuilder\Library\Motion\MotionPreset;

/**
 * S1: TokenSource over the design file, for a site without Variflow Tokens. It answers as the
 * Integration API does for the same schemes, variants, tokens and grid (has() follows the same
 * rules as FakeIntegration's), so parts, trees, rendering and the editor work unchanged. Output
 * differs only for tokens: their value as written, since there are no --vf- variables.
 */
final class DesignTokens implements TokenSource
{
    public function __construct(public readonly DesignFile $design)
    {
    }

    public function has(string $path, ?string $type = null): bool
    {
        if ($path === '') {
            return false;
        }
        if (str_starts_with($path, 'scheme:')) {
            return $type === null && isset($this->design->schemes[substr($path, 7)]);
        }
        if (str_starts_with($path, 'motion:')) {
            return $type === null && $this->design->motion?->preset(substr($path, 7)) !== null;
        }
        if (str_contains($path, ':')) {
            return $type === null && $this->variant($path) !== null;
        }
        $token = $this->token($path);
        if ($token !== null) {
            return $type === null || $token['type'] === $type;
        }
        $prefix = rtrim($path, '.') . '.';
        foreach ($this->design->tokens as $t) {
            if (str_starts_with($t['path'], $prefix) && ($type === null || $t['type'] === $type)) {
                return true;
            }
        }

        return false;
    }

    public function tokens(string $group, ?string $type = null): array
    {
        $prefix = rtrim($group, '.') . '.';
        $out = [];
        foreach ($this->design->tokens as $t) {
            if (str_starts_with($t['path'], $prefix) && ($type === null || $t['type'] === $type)) {
                $out[] = $t;
            }
        }

        return $out;
    }

    public function grid(): ?array
    {
        return $this->design->grid->toArray();
    }

    public function variants(?string $group = null): array
    {
        if ($group === null) {
            return $this->design->variants;
        }
        $key = str_starts_with($group, 'component.') ? substr($group, 10) : $group;
        foreach ($this->design->variants as $g) {
            if ($g['key'] === $key) {
                return [$g];
            }
        }

        return [];
    }

    /**
     * D1: the design file's motion presets in the Integration API's motion() shape (name, ref, kind,
     * attribute, label, description, moves, preview). Null when it has none: motion controls are
     * then hidden, as below Integration API 7.
     */
    public function motion(): ?array
    {
        $motion = $this->design->motion;
        if ($motion === null) {
            return null;
        }
        $out = [];
        foreach ($motion->presets() as $p) {
            $pv = $p->preview;
            $preview = ['motion' => $p->kind, 'duration' => $pv['duration'] ?? null, 'delay' => $pv['delay'] ?? null, 'easing' => $pv['easing'] ?? null];
            if ($p->isEntrance()) {
                $preview['from'] = array_filter(['opacity' => $pv['opacity'] ?? null, 'translate' => $pv['translate'] ?? null, 'scale' => $pv['scale'] ?? null], fn ($v) => $v !== null);
            } else {
                foreach (MotionPreset::STATES as $state) {
                    if (is_array($pv[$state] ?? null)) {
                        $preview[$state] = $pv[$state];
                    }
                }
            }
            $out[] = [
                'name' => $p->name,
                'ref' => 'motion:' . $p->name,
                'kind' => $p->kind,
                'attribute' => $p->attribute(),
                'label' => $p->label,
                'description' => $p->description,
                'moves' => $p->moves(),
                'preview' => $preview,
            ];
        }

        return $out;
    }

    /** D1: the motion stylesheet for the design file's presets, values as written; null without any. */
    public function motionCss(bool $minify = true): ?string
    {
        $motion = $this->design->motion;

        return $motion === null ? null : (new MotionCompiler(fn (string $value): string => $value))->compile($motion, 'vf', $minify);
    }

    public function output(string $reference, string $modifier = ''): string
    {
        if (str_starts_with($reference, 'scheme:')) {
            $s = $this->design->schemes[substr($reference, 7)] ?? null;

            return $s === null ? '' : match ($modifier) {
                '' => 'data-vf-scheme="' . $s['name'] . '"',
                'class' => 'vf-scheme-' . $s['name'],
                'handle' => $s['name'],
                'name' => 'scheme:' . $s['name'],
                'label' => $s['label'],
                default => '',
            };
        }
        if (str_starts_with($reference, 'motion:')) {
            $m = $this->design->motion?->preset(substr($reference, 7));

            return $m === null ? '' : match ($modifier) {
                '', 'handle' => $m->name,
                'attribute' => $m->attribute() . '="' . $m->name . '"',
                'kind' => $m->kind,
                'name' => 'motion:' . $m->name,
                'label' => $m->label,
                default => '',
            };
        }
        if (str_contains($reference, ':')) {
            $v = $this->variant($reference);

            return $v === null ? '' : match ($modifier) {
                '', 'name' => $v['ref'],
                'handle' => $v['name'],
                'label' => $v['label'],
                default => '',
            };
        }
        $t = $this->token($reference);

        return $t === null ? '' : match ($modifier) {
            '', 'value' => (string) $t['value'],
            'name' => (string) $t['path'],
            'label' => (string) $t['label'],
            default => '',
        };
    }

    /** @return array<string, mixed>|null */
    private function token(string $path): ?array
    {
        foreach ($this->design->tokens as $t) {
            if ($t['path'] === $path) {
                return $t;
            }
        }

        return null;
    }

    /** @return array<string, mixed>|null */
    private function variant(string $ref): ?array
    {
        foreach ($this->design->variants as $g) {
            foreach ($g['variants'] as $v) {
                if ($v['ref'] === $ref) {
                    return $v;
                }
            }
        }

        return null;
    }
}
