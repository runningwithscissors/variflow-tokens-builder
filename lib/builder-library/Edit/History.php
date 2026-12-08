<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Edit;

/**
 * A part's revisions, kept as the control panel saves and deletes it: what a save keeps, and how
 * many. Every save keeps the saved version (so the newest revision is what's on disk), and first
 * what was on disk when that differs from the newest revision, so an edit made outside the
 * control panel isn't lost either. A delete keeps the last version, then a deletion.
 */
final class History
{
    /** Revisions kept per part. */
    public const KEEP = 20;

    public function __construct(private readonly RevisionStore $store, private readonly int $keep = self::KEEP)
    {
    }

    public function store(): RevisionStore
    {
        return $this->store;
    }

    /** After $next replaced $was. */
    public function saved(int $siteId, PartSource $was, PartSource $next, int $memberId, int $at): void
    {
        $this->keepDisk($siteId, $was, $at);
        $this->store->add(Revision::of($siteId, $next, $next->exists() ? Revision::SAVED : Revision::DELETED, $memberId, $at));
        $this->store->prune($siteId, $next->kind, $next->name, $this->keep);
    }

    private function keepDisk(int $siteId, PartSource $was, int $at): void
    {
        if (! $was->exists()) {
            return;
        }
        $latest = $this->store->list($siteId, $was->kind, $was->name, 1)[0] ?? null;
        if ($latest === null || $latest->hash() !== $was->hash()) {
            $this->store->add(Revision::of($siteId, $was, Revision::DISK, 0, max(0, $at - 1)));
        }
    }
}
