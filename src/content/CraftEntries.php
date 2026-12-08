<?php

namespace BisonDigital\VariflowBuilder\Craft\content;

use BisonDigital\VariflowBuilder\Library\Parts\Query;
use BisonDigital\VariflowBuilder\Library\Render\EntrySource;
use Craft;
use craft\elements\Category;
use craft\elements\db\EntryQuery;
use craft\elements\Entry;

/**
 * A query component's entries in Craft: the schema's "channels" are section handles, its status
 * "open" is a live entry (Craft's live already means published and not expired), the editor's
 * categories filter by relation (any of a control's categories; every control), in the schema's
 * order, up to the limit. One query per distinct configuration per request.
 *
 * Rows carry EE's keys, which the renderer escapes (entry_id, title, url_title, entry_date,
 * permalink, channel, status, author_id, the mapped fields) and Craft's names for partials:
 * id, slug, url, postDate (a timestamp; |date formats it).
 */
final class CraftEntries implements EntrySource
{
    /** @var array<string, mixed> */
    private static array $cache = [];

    public static int $queries = 0;

    public function __construct(private readonly int $siteId)
    {
    }

    public function entries(Query $query, array $categories, int $limit): array
    {
        $key = md5(serialize([$this->siteId, $query->toArray(), $categories, $limit]));
        if (array_key_exists($key, self::$cache)) {
            return self::$cache[$key];
        }
        $q = $this->published($query->channels, $query->status);
        if ($q === null) {
            return self::$cache[$key] = [];
        }
        foreach ($categories as $control => $values) {
            $ids = $this->categoryIds($query->controls[$control]['group'] ?? null, $values);
            if ($ids === []) {
                return self::$cache[$key] = [];
            }
            $q->andRelatedTo(['targetElement' => $ids]);
        }
        $column = ['date' => 'postDate', 'title' => 'title', 'edit_date' => 'dateUpdated', 'entry_id' => 'elements.id'][$query->orderBy] ?? null;
        $sort = strtolower($query->sort) === 'asc' ? SORT_ASC : SORT_DESC;
        if ($column !== null) {
            $q->orderBy([$column => $sort, 'elements.id' => $sort])->limit($limit);
        }
        self::$queries++;
        $entries = $q->all();
        if ($column === null) {
            shuffle($entries);
            $entries = array_slice($entries, 0, $limit);
        }

        return self::$cache[$key] = $this->rows($entries, $query->fields);
    }

    public function picked(array $ids, array $channels, array $status, array $fields): array
    {
        $ids = array_values(array_unique(array_filter($ids, fn ($id) => is_int($id) && $id > 0)));
        $key = md5(serialize([$this->siteId, 'picked', $ids, $channels, $status, $fields]));
        if (array_key_exists($key, self::$cache)) {
            return self::$cache[$key];
        }
        $q = $ids === [] ? null : $this->published($channels, $status);
        if ($q === null) {
            return self::$cache[$key] = [];
        }
        self::$queries++;
        $out = [];
        foreach ($this->rows($q->id($ids)->all(), $fields) as $row) {
            $out[(int) $row['entry_id']] = $row;
        }

        return self::$cache[$key] = $out;
    }

    /** Forget cached results (tests, the smoke check). */
    public static function reset(): void
    {
        self::$cache = [];
        self::$queries = 0;
    }

    /**
     * Live entries of these sections on this site; null when none of the sections exists, or no
     * status asked for maps to Craft's (only "open" does: live).
     *
     * @param list<string> $channels
     * @param list<string> $status
     */
    private function published(array $channels, array $status): ?EntryQuery
    {
        $sections = array_values(array_filter(array_map(fn (string $h) => Craft::$app->getEntries()->getSectionByHandle($h)?->handle, $channels)));
        if ($sections === [] || ! in_array('open', array_map('strtolower', $status), true)) {
            return null;
        }

        return Entry::find()->section($sections)->siteId($this->siteId)->status(Entry::STATUS_LIVE);
    }

    /**
     * Category IDs in a group (by ID, handle or name) for IDs or slugs.
     *
     * @param list<int|string> $values
     * @return list<int>
     */
    private function categoryIds(mixed $group, array $values): array
    {
        $g = null;
        foreach (Craft::$app->getCategories()->getAllGroups() as $candidate) {
            if ($candidate->id === $group || $candidate->handle === $group || $candidate->name === $group) {
                $g = $candidate;
            }
        }
        if ($g === null || $values === []) {
            return [];
        }
        $ids = array_values(array_filter($values, 'is_int'));
        $slugs = array_values(array_filter($values, 'is_string'));
        $q = Category::find()->groupId($g->id)->siteId($this->siteId)->status(null);
        $found = [];
        if ($ids !== []) {
            $found = array_merge($found, (clone $q)->id($ids)->ids());
        }
        if ($slugs !== []) {
            $found = array_merge($found, (clone $q)->slug($slugs)->ids());
        }

        return array_values(array_unique(array_map('intval', $found)));
    }

    /**
     * @param list<Entry>           $entries
     * @param array<string, string> $fields variable name => field handle
     * @return list<array<string, mixed>>
     */
    private function rows(array $entries, array $fields): array
    {
        $rows = [];
        foreach ($entries as $entry) {
            $date = (int) $entry->postDate?->getTimestamp();
            $url = (string) $entry->getUrl();
            $row = [
                'entry_id' => (int) $entry->id,
                'title' => (string) $entry->title,
                'url_title' => (string) $entry->slug,
                'entry_date' => $date,
                'permalink' => $url,
                'channel' => (string) $entry->getSection()?->handle,
                'status' => 'open',
                'author_id' => (int) $entry->getAuthorId(),
                'id' => (string) $entry->id,
                'slug' => htmlspecialchars((string) $entry->slug, ENT_QUOTES),
                'url' => htmlspecialchars($url, ENT_QUOTES),
                'postDate' => (string) $date,
            ];
            foreach ($fields as $name => $handle) {
                $row[$name] = self::text($entry, $handle);
            }
            $rows[] = $row;
        }

        return $rows;
    }

    /** A field's value as text a partial prints: plain text escaped, rich text (Markup) as it is, an asset's URL. */
    private static function text(Entry $entry, string $handle): string
    {
        try {
            $value = $entry->getFieldValue($handle);
        } catch (\Throwable) {
            return '';
        }
        if ($value instanceof \craft\elements\db\AssetQuery) {
            return htmlspecialchars((string) $value->one()?->getUrl(), ENT_QUOTES);
        }
        if ($value instanceof \Twig\Markup || $value instanceof \craft\ckeditor\data\FieldData) {
            return (string) $value;
        }

        return is_scalar($value) || $value instanceof \Stringable ? htmlspecialchars((string) $value, ENT_QUOTES) : '';
    }
}
