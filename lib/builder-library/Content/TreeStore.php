<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Content;

/**
 * Where Builder fields keep their trees: in EE, each Builder field's data column on its
 * entries (DbTreeStore); in tests, memory.
 */
interface TreeStore
{
    /** Whether the storage is there (Builder installed). */
    public function available(): bool;

    /**
     * Stored trees on a site: one row per entry and Builder field with a non-empty value. With
     * $entryId, only that entry's; with $contains, only values holding that text (a pre-filter).
     *
     * @return list<array{entry_id: int, field_id: int, title: string, data: string}>
     */
    public function rows(int $siteId, ?int $entryId = null, ?string $contains = null): array;

    /** The stored value now, or null when the entry or field is gone (or isn't a Builder field). */
    public function read(int $entryId, int $fieldId): ?string;

    /** Write $to where the value is still exactly $from. Whether it wrote. */
    public function write(int $entryId, int $fieldId, string $from, string $to): bool;
}
