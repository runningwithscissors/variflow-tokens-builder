<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Parts;

/** What the live pass asks EE (not Tokens): channels, category groups, categories, upload directories and custom fields of a site, and (B5.5) picked entries. */
interface ContentLookup
{
    public function channel(string $name): bool;

    /** By ID or name. */
    public function categoryGroup(int|string $group): bool;

    /** By ID or name. */
    public function uploadDirectory(int|string $directory): bool;

    /** A category in a group (the group by ID or name; the category by ID or URL title). */
    public function category(int|string $group, int|string $category): bool;

    /** A custom field (short name) that a channel's entries have. */
    public function channelField(string $channel, string $field): bool;

    /**
     * B5.5: what an entries field needs to know about picked entries, on any site: entry ID =>
     * its site, channel (short name), status, entry date and expiration date (0: never). An ID
     * with no entry isn't in the result.
     *
     * @param list<int> $ids
     * @return array<int, array{site: int, channel: string, status: string, date: int, expires: int}>
     */
    public function entryFacts(array $ids): array;

    /** B5.5: the site this lookup is for (picked entries on another site are unavailable). */
    public function siteId(): int;
}
