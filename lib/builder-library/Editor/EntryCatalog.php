<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Editor;

/**
 * B5.5: where the entry picker finds entries. EE: Service\EeEntryCatalog (exp_channel_titles and
 * exp_channels); tests and the browser fixture: a list in memory.
 *
 * A fact is what the picker shows and checks: {id, site, channel (short name), status, date,
 * expires (0: never), title, author}.
 */
interface EntryCatalog
{
    /**
     * Picked entries by ID, on any site (the picker says why one isn't available). An ID with no
     * entry isn't in the result.
     *
     * @param list<int> $ids
     * @return array<int, array{id: int, site: int, channel: string, status: string, date: int, expires: int, title: string, author: int}>
     */
    public function find(array $ids): array;

    /**
     * Entries on the search's site, in its channels and statuses, whose title contains its text
     * (any case), newest first (entry date, then ID); in its own-only channels, only the
     * member's own. One page of them, and how many there are in all.
     *
     * @return array{rows: list<array{id: int, site: int, channel: string, status: string, date: int, expires: int, title: string, author: int}>, total: int}
     */
    public function search(EntrySearch $search): array;
}
