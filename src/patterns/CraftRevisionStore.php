<?php

namespace BisonDigital\VariflowBuilder\Craft\patterns;

use BisonDigital\VariflowBuilder\Library\Edit\Revision;
use BisonDigital\VariflowBuilder\Library\Edit\RevisionStore;
use Craft;
use craft\db\Query;
use craft\helpers\Db;

/** Part revisions in {{%variflow_builder_part_revisions}} (RevisionTable). No table: none kept. */
final class CraftRevisionStore implements RevisionStore
{
    public function add(Revision $r): Revision
    {
        Db::insert(RevisionTable::NAME, [
            'site_id' => $r->siteId,
            'kind' => $r->kind,
            'name' => $r->name,
            'schema' => $r->json,
            'partial' => $r->html,
            'note' => $r->note,
            'member_id' => $r->memberId,
            'created_at' => $r->createdAt,
        ]);

        return $r->withId((int) Craft::$app->getDb()->getLastInsertID());
    }

    public function list(int $siteId, string $kind, string $name, int $limit = 50): array
    {
        if (! self::exists()) {
            return [];
        }
        $rows = (new Query())->from(RevisionTable::NAME)->where(['site_id' => $siteId, 'kind' => $kind, 'name' => $name])
            ->orderBy(['created_at' => SORT_DESC, 'id' => SORT_DESC])->limit($limit)->all();

        return array_map([self::class, 'row'], $rows);
    }

    public function get(int $id): ?Revision
    {
        $row = self::exists() ? (new Query())->from(RevisionTable::NAME)->where(['id' => $id])->one() : null;

        return is_array($row) ? self::row($row) : null;
    }

    public function prune(int $siteId, string $kind, string $name, int $keep): void
    {
        if (! self::exists()) {
            return;
        }
        $keepIds = array_map(static fn (Revision $r) => $r->id, $this->list($siteId, $kind, $name, $keep));
        $where = ['and', ['site_id' => $siteId, 'kind' => $kind, 'name' => $name]];
        if ($keepIds !== []) {
            $where[] = ['not in', 'id', $keepIds];
        }
        Db::delete(RevisionTable::NAME, $where);
    }

    public function deleted(int $siteId): array
    {
        if (! self::exists()) {
            return [];
        }
        // Each part's newest revision, when that's a deletion.
        $newest = (new Query())->select(['id' => 'MAX([[id]])'])->from(RevisionTable::NAME)->where(['site_id' => $siteId])->groupBy(['kind', 'name']);
        $rows = (new Query())->from(RevisionTable::NAME)->where(['id' => $newest, 'note' => Revision::DELETED])
            ->orderBy(['created_at' => SORT_DESC, 'id' => SORT_DESC])->all();

        return array_map([self::class, 'row'], $rows);
    }

    /** @param array<string, mixed> $row */
    private static function row(array $row): Revision
    {
        return new Revision(
            (int) $row['id'],
            (int) $row['site_id'],
            (string) $row['kind'],
            (string) $row['name'],
            $row['schema'] === null ? null : (string) $row['schema'],
            $row['partial'] === null ? null : (string) $row['partial'],
            (string) $row['note'],
            (int) $row['member_id'],
            (int) $row['created_at'],
        );
    }

    private static function exists(): bool
    {
        return Craft::$app->getDb()->tableExists(RevisionTable::NAME);
    }
}
