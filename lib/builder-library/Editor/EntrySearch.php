<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Editor;

/** B5.5: one page of an entry picker search, already within the field's and the member's limits. */
final class EntrySearch
{
    /**
     * @param list<string> $channels short names
     * @param list<string> $statuses
     * @param list<string> $ownOnly  channels where the member sees only their own entries
     */
    public function __construct(
        public readonly int $siteId,
        public readonly array $channels,
        public readonly array $statuses,
        public readonly string $text,
        public readonly array $ownOnly,
        public readonly int $memberId,
        public readonly int $offset,
        public readonly int $limit,
    ) {
    }
}
