<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Editor;

use BisonDigital\VariflowBuilder\Library\Parts\PartSet;

/**
 * B7: the Library's groups (a component's or pattern's "group", "Media"), in order: the order
 * _sections/groups.json gives, then groups it doesn't name in the order parts first use them
 * (components, then patterns, as the loader reads them: by file name). Ungrouped parts are
 * "Other", always last (the editor adds it; it isn't in the list). A name groups.json gives that
 * no part uses isn't listed.
 */
final class LibraryGroups
{
    public const OTHER = 'Other';

    /** @return list<string> */
    public static function order(PartSet $set): array
    {
        $used = [];
        foreach ([...$set->components(), ...$set->patterns()] as $part) {
            if ($part->group !== null && $part->group !== self::OTHER && ! in_array($part->group, $used, true)) {
                $used[] = $part->group;
            }
        }
        $out = [];
        foreach ($set->groups ?? [] as $name) {
            if (in_array($name, $used, true)) {
                $out[] = $name;
            }
        }
        foreach ($used as $name) {
            if (! in_array($name, $out, true)) {
                $out[] = $name;
            }
        }

        return $out;
    }

    /**
     * Names in groups, in the Library's order, "Other" last: [group => [name…]]. For tests and the
     * settings form (components grouped as the Library shows them).
     *
     * @param list<\BisonDigital\VariflowBuilder\Library\Parts\Part> $parts
     * @return array<string, list<string>>
     */
    public static function grouped(PartSet $set, array $parts): array
    {
        $out = array_fill_keys(self::order($set), []);
        $out[self::OTHER] = [];
        foreach ($parts as $part) {
            $out[$part->group ?? self::OTHER][] = $part->name;
        }

        return array_filter($out, fn (array $names) => $names !== []);
    }
}
