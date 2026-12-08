<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Patterns;

/**
 * A pattern saved from the editor (B5): a row of variflow_builder_patterns. The same content as a
 * pattern file (name, label, description, icon, root, lock, editable, tree, version), plus the
 * row's id, site and who saved and changed it when (member IDs, Unix times). B9: its Library
 * thumbnail, a reference to an image file (Parts\Thumbnails), or null.
 */
final class SavedPattern
{
    /**
     * @param list<string> $editable
     * @param list<mixed>  $tree
     */
    public function __construct(
        public readonly ?int $id,
        public readonly int $siteId,
        public readonly string $name,
        public readonly string $label,
        public readonly string $description = '',
        public readonly ?string $icon = null,
        public readonly string $root = 'section',
        public readonly string $lock = 'open',
        public readonly array $editable = [],
        public readonly array $tree = [],
        public readonly int $version = 1,
        public readonly int $createdBy = 0,
        public readonly int $createdAt = 0,
        public readonly int $updatedBy = 0,
        public readonly int $updatedAt = 0,
        public readonly ?string $thumbnail = null,
    ) {
    }

    /** A copy with some properties changed (by name). @param array<string, mixed> $changes */
    public function with(array $changes): self
    {
        $now = get_object_vars($this);
        foreach ($changes as $k => $v) {
            if (! array_key_exists($k, $now)) {
                throw new \InvalidArgumentException('A saved pattern has no "' . $k . '".');
            }
            $now[$k] = $v;
        }

        return new self(...$now);
    }

    /** From a database row (editable and tree as JSON). @param array<string, mixed> $row */
    public static function fromRow(array $row): self
    {
        $json = static function (mixed $v): array {
            $d = is_string($v) ? json_decode($v, true) : $v;

            return is_array($d) ? $d : [];
        };

        return new self(
            isset($row['id']) ? (int) $row['id'] : null,
            (int) ($row['site_id'] ?? 1),
            (string) ($row['name'] ?? ''),
            (string) ($row['label'] ?? ''),
            (string) ($row['description'] ?? ''),
            isset($row['icon']) && $row['icon'] !== '' ? (string) $row['icon'] : null,
            (string) ($row['root'] ?? 'section'),
            (string) ($row['lock'] ?? 'open'),
            array_values(array_filter($json($row['editable'] ?? []), 'is_string')),
            array_values($json($row['tree'] ?? [])),
            max(1, (int) ($row['version'] ?? 1)),
            (int) ($row['created_by'] ?? 0),
            (int) ($row['created_at'] ?? 0),
            (int) ($row['updated_by'] ?? 0),
            (int) ($row['updated_at'] ?? 0),
            // B9: the column is added by the update to 1.1 (PatternTable::ensure()); an older row has none.
            isset($row['thumbnail']) && trim((string) $row['thumbnail']) !== '' ? trim((string) $row['thumbnail']) : null,
        );
    }

    /** A database row (without the id). @return array<string, mixed> */
    public function toRow(): array
    {
        return [
            'site_id' => $this->siteId,
            'name' => $this->name,
            'label' => $this->label,
            'description' => $this->description,
            'icon' => $this->icon ?? '',
            'root' => $this->root,
            'lock' => $this->lock,
            'editable' => json_encode(array_values($this->editable)),
            'tree' => json_encode($this->tree, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'version' => $this->version,
            'created_by' => $this->createdBy,
            'created_at' => $this->createdAt,
            'updated_by' => $this->updatedBy,
            'updated_at' => $this->updatedAt,
            'thumbnail' => $this->thumbnail ?? '',
        ];
    }

    /** What a pattern file holds (PARTS.md's format), in the file's key order. @return array<string, mixed> */
    public function fileArray(): array
    {
        $out = ['name' => $this->name, 'label' => $this->label, 'description' => $this->description];
        if ($this->icon !== null && $this->icon !== '') {
            $out['icon'] = $this->icon;
        }
        if ($this->thumbnail !== null && $this->thumbnail !== '') {
            $out['thumbnail'] = $this->thumbnail;
        }
        $out += ['version' => $this->version, 'lock' => $this->lock, 'root' => $this->root];
        if ($this->lock === 'structured' && $this->editable !== []) {
            $out['editable'] = array_values($this->editable);
        }
        $out['tree'] = $this->tree;

        return $out;
    }

    /** The pattern file's text: two-space indents, like the hand-written ones, and a final newline. */
    public function fileJson(): string
    {
        $json = (string) json_encode(self::objects($this->fileArray()), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $json = (string) preg_replace_callback('/^( {4})+/m', fn (array $m) => str_repeat('  ', intdiv(strlen($m[0]), 4)), $json);

        return $json . "\n";
    }

    /** Arrays that are objects in the tree stay objects ({} for an empty "fields", say). */
    private static function objects(mixed $v): mixed
    {
        if (! is_array($v)) {
            return $v;
        }
        if ($v === []) {
            return $v;
        }
        if (array_is_list($v)) {
            return array_map([self::class, 'objects'], $v);
        }
        $o = new \stdClass();
        foreach ($v as $k => $x) {
            $o->{$k} = self::objects($x);
        }

        return $o;
    }
}
