<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Parts;

/**
 * A query component's fixed rules and the controls editors get. Channels and category groups are
 * checked against EE by the live pass (ContentLookup), not against Tokens.
 */
final class Query
{
    /** What every entry in {vfb:entries} has, besides the mapped fields. */
    public const ENTRY_VARIABLES = ['entry_id', 'title', 'url_title', 'entry_date', 'permalink', 'channel', 'status', 'author_id', 'count', 'total_results'];

    /**
     * @param list<string>                     $channels
     * @param list<string>                     $status
     * @param array<string, array<string, mixed>> $controls name => {type: category|limit, label, group?, multiple?, pointer}
     * @param array<string, string>               $fields   variable name => custom field short name
     */
    public function __construct(
        public readonly array $channels,
        public readonly array $status,
        public readonly string $orderBy,
        public readonly string $sort,
        public readonly int $limit,
        public readonly int $maxLimit,
        public readonly array $controls,
        public readonly bool $hideHeadingWhenEmpty,
        public readonly string $pointer,
        public readonly array $fields = [],
    ) {
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $controls = [];
        foreach ($this->controls as $name => $c) {
            unset($c['pointer']);
            $controls[$name] = $c;
        }

        return [
            'channels' => $this->channels,
            'status' => $this->status,
            'orderBy' => $this->orderBy,
            'sort' => $this->sort,
            'limit' => $this->limit,
            'maxLimit' => $this->maxLimit,
            'controls' => $controls,
            'fields' => $this->fields,
            'hideHeadingWhenEmpty' => $this->hideHeadingWhenEmpty,
        ];
    }
}
