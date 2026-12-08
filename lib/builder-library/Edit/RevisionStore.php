<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Edit;

/** Where part revisions are kept (EE: the variflow_builder_part_revisions table). */
interface RevisionStore
{
    /** Keeps $r and returns it with its ID. */
    public function add(Revision $r): Revision;

    /** A part's revisions, newest first. @return list<Revision> */
    public function list(int $siteId, string $kind, string $name, int $limit = 50): array;

    public function get(int $id): ?Revision;

    /** Removes all but a part's $keep newest revisions. */
    public function prune(int $siteId, string $kind, string $name, int $keep): void;

    /**
     * Parts whose newest revision is a deletion: what can be brought back.
     *
     * @return list<Revision> the deletions, newest first
     */
    public function deleted(int $siteId): array;
}
