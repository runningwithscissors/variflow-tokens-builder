<?php

namespace BisonDigital\VariflowBuilder\Craft\content;

use BisonDigital\VariflowBuilder\Library\Parts\ContentLookup;
use Craft;
use craft\elements\Category;
use craft\elements\Entry;

/**
 * What parts name, looked up in Craft for one site. Parts' schemas use EE's words, which mean:
 * a channel is a section (by handle), an upload directory a volume and a category group a category
 * group (each by ID, handle or name, since EE names them), a channel field a field in one of the
 * section's entry types (by handle).
 */
final class CraftContentLookup implements ContentLookup
{
    /** @var array<string, bool> */
    private array $cache = [];

    public function __construct(private readonly int $siteId)
    {
    }

    public function channel(string $name): bool
    {
        return $this->cache['c:' . $name] ??= (function () use ($name): bool {
            $section = Craft::$app->getEntries()->getSectionByHandle($name);

            return $section !== null && isset($section->getSiteSettings()[$this->siteId]);
        })();
    }

    public function categoryGroup(int|string $group): bool
    {
        return $this->cache['g:' . $group] ??= $this->group($group) !== null;
    }

    public function uploadDirectory(int|string $directory): bool
    {
        $volumes = Craft::$app->getVolumes();

        return $this->cache['u:' . $directory] ??= (function () use ($volumes, $directory): bool {
            if (is_int($directory)) {
                return $volumes->getVolumeById($directory) !== null;
            }
            foreach ($volumes->getAllVolumes() as $volume) {
                if ($volume->handle === $directory || $volume->name === $directory) {
                    return true;
                }
            }

            return false;
        })();
    }

    public function category(int|string $group, int|string $category): bool
    {
        return $this->cache['k:' . $group . '|' . $category] ??= (function () use ($group, $category): bool {
            $g = $this->group($group);
            if ($g === null) {
                return false;
            }
            $query = Category::find()->groupId($g->id)->siteId($this->siteId)->status(null);

            return (is_int($category) ? $query->id($category) : $query->slug($category))->exists();
        })();
    }

    public function channelField(string $channel, string $field): bool
    {
        return $this->cache['f:' . $channel . '|' . $field] ??= (function () use ($channel, $field): bool {
            $section = Craft::$app->getEntries()->getSectionByHandle($channel);
            foreach ($section?->getEntryTypes() ?? [] as $type) {
                if ($type->getFieldLayout()->getFieldByHandle($field) !== null) {
                    return true;
                }
            }

            return false;
        })();
    }

    public function entryFacts(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id) => $id > 0)));
        if ($ids === []) {
            return [];
        }
        $out = [];
        foreach (Entry::find()->id($ids)->siteId('*')->unique()->status(null)->all() as $entry) {
            $out[(int) $entry->id] = [
                'site' => (int) $entry->siteId,
                'channel' => (string) $entry->getSection()?->handle,
                // EE's words: "open" when switched on; scheduled and expired come from the dates.
                'status' => $entry->enabled && $entry->getEnabledForSite() ? 'open' : 'closed',
                'date' => (int) $entry->postDate?->getTimestamp(),
                'expires' => (int) $entry->expiryDate?->getTimestamp(),
            ];
        }

        return $out;
    }

    public function siteId(): int
    {
        return $this->siteId;
    }

    private function group(int|string $group): ?\craft\models\CategoryGroup
    {
        $categories = Craft::$app->getCategories();

        if (is_int($group)) {
            return $categories->getGroupById($group);
        }
        foreach ($categories->getAllGroups() as $g) {
            if ($g->handle === $group || $g->name === $group) {
                return $g;
            }
        }

        return null;
    }
}
