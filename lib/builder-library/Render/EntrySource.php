<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Render;

use BisonDigital\VariflowBuilder\Library\Parts\Query;

/**
 * Runs a query component's query (and, B5.5, fetches an entries field's picks): the schema's channels, statuses and order, with the editor's
 * category filters and limit (already within the caps). In EE it's EE's models; results are
 * cached per request by the query's signature.
 */
interface EntrySource
{
    /**
     * @param array<string, list<int|string>> $categories control name => category IDs or URL titles (any of them)
     * @return list<array<string, mixed>> one row per entry: entry_id, title, url_title, entry_date (a
     *                                    timestamp), permalink, channel, status, author_id, and the
     *                                    schema's mapped fields by variable name
     */
    public function entries(Query $query, array $categories, int $limit): array;

    /**
     * B5.5: an entries field's picks, in one query: those of $ids on this site, in $channels and
     * $status, published (entry date not in the future) and not expired, keyed by entry ID (the
     * renderer puts them in the editor's order). Rows as entries() gives them.
     *
     * @param list<int>             $ids
     * @param list<string>          $channels
     * @param list<string>          $status
     * @param array<string, string> $fields variable name => custom field short name
     * @return array<int, array<string, mixed>>
     */
    public function picked(array $ids, array $channels, array $status, array $fields): array;
}
