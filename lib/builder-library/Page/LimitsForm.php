<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Page;

use BisonDigital\VariflowBuilder\Library\Parts\PartSet;

/**
 * B9: the field settings form's limits, as posted: each section shell's and component's "At most
 * [ ] per page" box (vfb_limit[<kind>:<name>]) and "Most sections per page" (vfb_max_sections). CMS-neutral,
 * so the EE fieldtype and Builder for Craft read and check a post the same way.
 *
 *   posted()    the post with vfb_limits made from the boxes of ticked parts (blank: no limit)
 *   problems()  each box that isn't blank or a whole number 1–99 ("Hero: "0"."), for ticked parts
 *
 * An unticked part's box is hidden in the form and ignored: the part can't be added, so its limit
 * doesn't apply. The default section's shell is a ticked shell like any other.
 */
final class LimitsForm
{
    /** The ticked shells and components, as limit keys ("section:hero", "component:quote"). @return list<string> */
    public static function ticked(array $data, ?PartSet $set = null): array
    {
        $names = function (string $key, array $all) use ($data): array {
            $v = $data[$key] ?? null;
            if ($v === 'all' || $v === ['all']) {
                return $all;
            }

            return array_values(array_filter((array) $v, 'is_string'));
        };

        return array_merge(
            array_map(fn (string $n) => 'section:' . $n, $names('vfb_sections', array_map(fn ($p) => $p->name, $set?->sections() ?? []))),
            array_map(fn (string $n) => 'component:' . $n, $names('vfb_components', array_map(fn ($p) => $p->name, $set?->components() ?? []))),
        );
    }

    /** The post with vfb_limits from the ticked parts' boxes (vfb_limit is left for the caller to drop). @return array<string, mixed> */
    public static function posted(array $data, ?PartSet $set = null): array
    {
        if (! isset($data['vfb_limit']) || ! is_array($data['vfb_limit'])) {
            return $data;
        }
        $ticked = self::ticked($data, $set);
        $limits = [];
        foreach ($data['vfb_limit'] as $name => $v) {
            $v = trim((string) $v);
            if ($v !== '' && in_array((string) $name, $ticked, true)) {
                $limits[(string) $name] = $v;
            }
        }
        $data['vfb_limits'] = $limits;

        return $data;
    }

    /** @return list<string> one sentence per box that isn't blank or 1–99 */
    public static function problems(array $data, ?PartSet $set = null, string $maxSectionsLabel = 'Most sections per page'): array
    {
        $ok = fn (string $v) => $v === '' || FieldSettings::limit($v) !== null;
        $ticked = self::ticked($data, $set);
        $out = [];
        foreach ((array) ($data['vfb_limit'] ?? []) as $name => $v) {
            $v = trim((string) $v);
            if (! in_array((string) $name, $ticked, true) || $ok($v)) {
                continue;
            }
            [$kind, $part] = array_pad(explode(':', (string) $name, 2), 2, '');
            $label = ($kind === 'section' ? $set?->section($part)?->label : $set?->component($part)?->label) ?? $part;
            $out[] = sprintf('%s: "%s".', $label, $v);
        }
        $max = trim((string) ($data['vfb_max_sections'] ?? ''));
        if (! $ok($max)) {
            $out[] = sprintf('%s: "%s".', $maxSectionsLabel, $max);
        }

        return $out;
    }
}
