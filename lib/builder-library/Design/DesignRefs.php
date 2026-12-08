<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Design;

/**
 * D2: the references a design file offers pages, as pages store them: "scheme:dark",
 * "button:outline", "space.xl", "motion:rise". What an edit removes is what pages might still use.
 */
final class DesignRefs
{
    /** @return array<string, string> reference => what it is ("Scheme", "Style", "Value", "Motion") */
    public static function of(DesignFile $file): array
    {
        $out = [];
        foreach (array_keys($file->schemes) as $name) {
            $out['scheme:' . $name] = 'Scheme';
        }
        foreach ($file->variants as $g) {
            foreach ($g['variants'] as $v) {
                $out[(string) $v['ref']] = 'Style';
            }
        }
        foreach ($file->tokens as $t) {
            $out[(string) $t['path']] = 'Value';
        }
        foreach ($file->motion?->presets() ?? [] as $p) {
            $out['motion:' . $p->name] = 'Motion';
        }

        return $out;
    }

    /** @return array<string, string> what $before offers that $after doesn't */
    public static function removed(DesignFile $before, DesignFile $after): array
    {
        return array_diff_key(self::of($before), self::of($after));
    }
}
