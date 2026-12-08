<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Parts;

use BisonDigital\VariflowBuilder\Library\Json\LineMap;

/**
 * A pattern: a tree fragment, no partial. Root "section": the tree is a list of sections; root
 * "content": a list of what a column holds. B5: a pattern is a file (patterns/*.pattern.json, a
 * developer's) or saved in the database from the editor (`source` "db", `file` "saved:<name>",
 * `saved` the row's id and who saved it when). Everything downstream treats both alike.
 */
final class Pattern extends Part
{
    public const LOCKED = 'locked';
    public const STRUCTURED = 'structured';
    public const OPEN = 'open';

    public const SOURCE_FILE = 'file';
    public const SOURCE_DB = 'db';

    /**
     * @param list<string> $editable structured: the appearance options editors may still change
     * @param list<mixed>  $tree
     */
    public function __construct(
        string $name,
        string $label,
        string $description,
        ?string $icon,
        int $version,
        string $file,
        LineMap $lines,
        public readonly string $lock,
        public readonly string $root,
        public readonly array $editable,
        public readonly array $tree,
        /** The narrowest slot, in page columns, a content pattern fits in; set by the live pass. */
        public ?int $minSlot = null,
        /** "file" (a developer's patterns/*.pattern.json) or "db" (saved from the editor, B5). */
        public readonly string $source = self::SOURCE_FILE,
        /** @var array{id: int, createdBy: int, createdAt: int, updatedBy: int, updatedAt: int}|null a saved pattern's row */
        public readonly ?array $saved = null,
    ) {
        parent::__construct($name, $label, $description, $icon, $version, $file, null, [], [], $lines);
    }

    public function kind(): string
    {
        return self::PATTERN;
    }

    public function toArray(): array
    {
        return parent::toArray() + ['lock' => $this->lock, 'root' => $this->root, 'editable' => $this->editable, 'minSlot' => $this->minSlot, 'tree' => $this->tree, 'source' => $this->source] + ($this->saved === null ? [] : ['saved' => $this->saved]);
    }
}
