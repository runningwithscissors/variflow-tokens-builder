<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Edit;

/**
 * One version of a part's two files, kept when the control panel saves or deletes it.
 *
 *   saved     what a member saved
 *   disk      what was on disk before a save, when it differs from the last revision kept (an
 *             edit made outside the control panel, so it isn't lost)
 *   deleted   the part was deleted (both files null)
 */
final class Revision
{
    public const SAVED = 'saved';
    public const DISK = 'disk';
    public const DELETED = 'deleted';

    public function __construct(
        public readonly ?int $id,
        public readonly int $siteId,
        public readonly string $kind,
        public readonly string $name,
        public readonly ?string $json,
        public readonly ?string $html,
        public readonly string $note,
        public readonly int $memberId,
        public readonly int $createdAt,
    ) {
    }

    public static function of(int $siteId, PartSource $source, string $note, int $memberId, int $at): self
    {
        return new self(null, $siteId, $source->kind, $source->name, $source->json, $source->html, $note, $memberId, $at);
    }

    /** The revision's files as a part ($ext: the partial's extension, "html" in EE). */
    public function source(string $ext = 'html'): PartSource
    {
        return new PartSource($this->kind, $this->name, $this->json, $this->html, $ext);
    }

    public function hash(): string
    {
        return PartSource::hashOf($this->json, $this->html);
    }

    public function withId(int $id): self
    {
        return new self($id, $this->siteId, $this->kind, $this->name, $this->json, $this->html, $this->note, $this->memberId, $this->createdAt);
    }
}
