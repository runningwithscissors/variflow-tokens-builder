<?php

namespace BisonDigital\VariflowBuilder\Craft\patterns;

use BisonDigital\VariflowBuilder\Library\Patterns\PatternStore;
use BisonDigital\VariflowBuilder\Library\Patterns\SavedPattern;
use Craft;
use craft\db\Query;
use craft\helpers\Db;

/** Saved patterns in {{%variflow_builder_patterns}} (PatternTable). Rows per site are read once a request. */
final class CraftPatternStore implements PatternStore
{
    /** @var array<int, list<SavedPattern>> */
    private array $cache = [];

    public function all(int $siteId): array
    {
        if (isset($this->cache[$siteId])) {
            return $this->cache[$siteId];
        }
        if (! self::exists()) {
            return $this->cache[$siteId] = [];
        }
        $rows = (new Query())->from(PatternTable::NAME)->where(['site_id' => $siteId])->orderBy(['name' => SORT_ASC])->all();

        return $this->cache[$siteId] = array_map([SavedPattern::class, 'fromRow'], $rows);
    }

    public function get(int $id): ?SavedPattern
    {
        $row = self::exists() ? (new Query())->from(PatternTable::NAME)->where(['id' => $id])->one() : null;

        return is_array($row) ? SavedPattern::fromRow($row) : null;
    }

    public function byName(int $siteId, string $name): ?SavedPattern
    {
        $row = self::exists() ? (new Query())->from(PatternTable::NAME)->where(['site_id' => $siteId, 'name' => $name])->one() : null;

        return is_array($row) ? SavedPattern::fromRow($row) : null;
    }

    public function save(SavedPattern $pattern): SavedPattern
    {
        $this->cache = [];
        $row = $pattern->toRow();
        if ($pattern->id === null) {
            Db::insert(PatternTable::NAME, $row);

            return $pattern->with(['id' => (int) Craft::$app->getDb()->getLastInsertID()]);
        }
        Db::update(PatternTable::NAME, $row, ['id' => $pattern->id]);

        return $pattern;
    }

    public function delete(int $id): void
    {
        $this->cache = [];
        Db::delete(PatternTable::NAME, ['id' => $id]);
    }

    public function forget(): void
    {
        $this->cache = [];
    }

    private static function exists(): bool
    {
        return Craft::$app->getDb()->tableExists(PatternTable::NAME);
    }
}
