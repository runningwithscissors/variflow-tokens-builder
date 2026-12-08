<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Content;

use BisonDigital\Variflow\EE\Integration\CellKey;
use BisonDigital\Variflow\EE\Integration\ContentSource;
use BisonDigital\Variflow\EE\Integration\SourceCell;
use BisonDigital\VariflowBuilder\Library\Page\PageTree;
use BisonDigital\VariflowBuilder\Library\Parts\PartSet;

/**
 * Builder pages as a Variflow Tokens content source (registered through the
 * variflow_content_sources hook), so usage, the build guard, renames, remaps and Undo cover the
 * token references inside Builder trees.
 *
 * A cell is one reference on one node: item ID "<field id>:<node id>:<key>" (Cells), entry the
 * page's entry, fieldId the Builder field. replace() rewrites that one value inside the stored
 * JSON, only where it still holds $from, and only if the whole value hasn't changed since it was
 * read (a compare-and-set on the field's data).
 *
 * Tokens re-reads an entry's cells after it saves, once EE has written the field data (Tokens
 * 1.3.0 syncs again after an update), so this source always reads the table.
 */
final class BuilderSource implements ContentSource
{
    public const NAME = 'variflow_builder';

    /** @param (\Closure(int): ?PartSet)|null $parts a site's parts, for readable descriptions */
    public function __construct(private readonly TreeStore $store, private readonly ?\Closure $parts = null)
    {
    }

    public function name(): string
    {
        return self::NAME;
    }

    public function available(): bool
    {
        return $this->store->available();
    }

    public function cells(int $siteId): iterable
    {
        return $this->toCells($siteId, $this->rows($siteId));
    }

    public function cellsFor(int $siteId, int $entryId): iterable
    {
        return $this->toCells($siteId, $this->rows($siteId, $entryId));
    }

    public function find(int $siteId, string $reference): iterable
    {
        $reference = trim($reference);
        if ($reference === '') {
            return [];
        }
        $out = [];
        foreach ($this->toCells($siteId, $this->rows($siteId, null, '"' . $reference . '"')) as $cell) {
            if (trim($cell->value) === $reference) {
                $out[] = $cell;
            }
        }

        return $out;
    }

    public function replace(CellKey $key, string $from, ?string $to): bool
    {
        if ($key->source !== self::NAME || preg_match('/^(\d+):([a-z][a-z0-9_-]*):(look|variant|appearance\.[a-z][a-z0-9_]*)$/', $key->itemId, $m) !== 1) {
            return false;
        }
        $fieldId = (int) $m[1];
        if ($key->entryId < 1 || ($key->fieldId !== 0 && $key->fieldId !== $fieldId)) {
            return false;
        }
        $stored = $this->store->read($key->entryId, $fieldId);
        if ($stored === null || trim($stored) === '') {
            return false;
        }
        try {
            $tree = PageTree::decode($stored);
        } catch (\InvalidArgumentException) {
            return false;
        }
        $found = PageTree::find($tree, $m[2]);
        if ($found === null || trim((string) (Cells::refs($found['node'])[$m[3]] ?? '')) !== trim($from)) {
            return false;
        }
        $changed = Cells::set($tree, $m[2], $m[3], $to);
        if ($changed === null) {
            return false;
        }

        return $this->store->write($key->entryId, $fieldId, $stored, PageTree::encode($changed));
    }

    /**
     * The cells of one page, as recordUsage() wants them after a save.
     *
     * @return list<SourceCell>
     */
    public function pageCells(int $siteId, int $entryId, int $fieldId, string $title, array $tree): array
    {
        return $this->cellsOf($siteId, ['entry_id' => $entryId, 'field_id' => $fieldId, 'title' => $title], $tree);
    }

    /** @return list<array{entry_id: int, field_id: int, title: string, data: string}> */
    private function rows(int $siteId, ?int $entryId = null, ?string $contains = null): array
    {
        return array_values($this->store->rows($siteId, $entryId, $contains));
    }

    /** @param list<array{entry_id: int, field_id: int, title: string, data: string}> $rows @return list<SourceCell> */
    private function toCells(int $siteId, array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            try {
                $tree = PageTree::decode($row['data']);
            } catch (\InvalidArgumentException) {
                continue;
            }
            array_push($out, ...$this->cellsOf($siteId, $row, $tree));
        }

        return $out;
    }

    /** @param array{entry_id: int, field_id: int, title: string} $row @return list<SourceCell> */
    private function cellsOf(int $siteId, array $row, array $tree): array
    {
        $set = $this->parts === null ? null : ($this->parts)($siteId);
        $out = [];
        foreach (Cells::of($tree, $row['field_id'], $row['title'], $set) as $c) {
            $out[] = new SourceCell(
                new CellKey(self::NAME, $siteId, $row['entry_id'], $c['item'], $row['field_id']),
                $c['value'],
                mb_substr($c['description'], 0, 255),
                'publish/edit/entry/' . $row['entry_id'],
            );
        }

        return $out;
    }
}
