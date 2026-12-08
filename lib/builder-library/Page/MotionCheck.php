<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Page;

use BisonDigital\VariflowBuilder\Library\Parts\Control;
use BisonDigital\VariflowBuilder\Library\Parts\PartSet;
use BisonDigital\VariflowBuilder\Library\Tokens\MotionPresets;
use BisonDigital\VariflowBuilder\Library\Tokens\TokenSource;

/**
 * M3 (1.2.0): the publish check's motion advice. More than MAX parts on one page with an entrance
 * is a lot of motion: a warning in the check, never a refusal (too much motion is a design smell,
 * not an error). A part counts when it has an entrance the live build has: its own value
 * ("motion:rise"), or its control's default; a layout's counts too. Nothing below Integration
 * API 7, where pages output no motion.
 */
final class MotionCheck
{
    public const MAX = 6;
    public const CODE = 'motion_busy';

    /**
     * The ids of the page's nodes with an entrance, in page order.
     *
     * @return list<string>
     */
    public static function entrances(array $tree, PartSet $set, ?TokenSource $tokens): array
    {
        $presets = MotionPresets::of($tokens, 'entrance');
        if ($presets === null || $presets === []) {
            return [];
        }
        $out = [];
        foreach (PageTree::walk($tree) as $e) {
            $node = $e['node'];
            $appearance = is_array($node['appearance'] ?? null) ? $node['appearance'] : [];
            if ($e['kind'] === 'layout') {
                $name = MotionPresets::name($appearance[Control::ENTRANCE] ?? null);
            } else {
                $part = $e['kind'] === 'section' ? $set->section((string) ($node['section'] ?? '')) : $set->component((string) ($node['type'] ?? ''));
                $control = $part?->controls[Control::ENTRANCE] ?? null;
                $name = $control === null ? null : MotionPresets::chosen($control, $appearance);
            }
            if ($name !== null && isset($presets[$name]) && is_string($node['id'] ?? null)) {
                $out[] = $node['id'];
            }
        }

        return $out;
    }

    /**
     * The advice, for the validate endpoint's `advice`: [] or one {code, message, count, ids}.
     *
     * @return list<array{code: string, message: string, count: int, ids: list<string>}>
     */
    public static function advice(array $tree, PartSet $set, ?TokenSource $tokens): array
    {
        $ids = self::entrances($tree, $set, $tokens);
        if (count($ids) <= self::MAX) {
            return [];
        }

        return [[
            'code' => self::CODE,
            'message' => sprintf('%d parts of this page have an entrance. More than %d is a lot of motion, so keep entrances for what matters most.', count($ids), self::MAX),
            'count' => count($ids),
            'ids' => $ids,
        ]];
    }
}
