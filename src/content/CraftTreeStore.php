<?php

namespace BisonDigital\VariflowBuilder\Craft\content;

use BisonDigital\VariflowBuilder\Craft\fields\BuilderField;
use BisonDigital\VariflowBuilder\Library\Content\TreeStore;
use BisonDigital\VariflowBuilder\Library\Page\PageTree;
use Craft;
use craft\elements\Entry;
use craft\helpers\ElementHelper;

/**
 * Builder fields' trees in Craft: each Builder field's value on canonical entries (drafts and
 * revisions aren't content), read and written through the element API, so a rewrite leaves a
 * revision. field_id is the Builder field's ID.
 */
final class CraftTreeStore implements TreeStore
{
    public function available(): bool
    {
        return $this->fields() !== [];
    }

    public function rows(int $siteId, ?int $entryId = null, ?string $contains = null): array
    {
        $out = [];
        foreach ($this->fields() as $field) {
            $types = self::typesWith($field);
            if ($types === []) {
                continue;
            }
            $query = Entry::find()->siteId($siteId)->status(null)->drafts(false)->revisions(false)->typeId($types);
            if ($entryId !== null) {
                $query->id($entryId);
            }
            foreach ($query->all() as $entry) {
                $data = self::encoded($entry, $field);
                if ($data === null || ($contains !== null && ! str_contains($data, $contains))) {
                    continue;
                }
                $out[] = ['entry_id' => (int) $entry->id, 'field_id' => (int) $field->id, 'title' => (string) $entry->title, 'data' => $data];
            }
        }

        return $out;
    }

    public function read(int $entryId, int $fieldId): ?string
    {
        [$entry, $field] = $this->locate($entryId, $fieldId);

        return $entry === null ? null : self::encoded($entry, $field);
    }

    public function write(int $entryId, int $fieldId, string $from, string $to): bool
    {
        [$entry, $field] = $this->locate($entryId, $fieldId);
        if ($entry === null || self::encoded($entry, $field) !== $from) {
            return false;
        }
        $entry->setFieldValue($field->handle, PageTree::decode($to));

        return Craft::$app->getElements()->saveElement($entry, false);
    }

    /** @return list<int> entry types whose field layout has $field (only their entries are read) */
    private static function typesWith(BuilderField $field): array
    {
        $out = [];
        foreach (Craft::$app->getEntries()->getAllEntryTypes() as $type) {
            foreach ($type->getFieldLayout()->getCustomFields() as $f) {
                if ((int) $f->id === (int) $field->id) {
                    $out[] = (int) $type->id;
                    break;
                }
            }
        }

        return $out;
    }

    /** @return list<BuilderField> */
    private function fields(): array
    {
        return array_values(array_filter(Craft::$app->getFields()->getAllFields(), fn ($f) => $f instanceof BuilderField));
    }

    /** @return array{0: ?Entry, 1: ?BuilderField} */
    private function locate(int $entryId, int $fieldId): array
    {
        $field = Craft::$app->getFields()->getFieldById($fieldId);
        if (! $field instanceof BuilderField) {
            return [null, null];
        }
        $entry = Entry::find()->id($entryId)->status(null)->site('*')->unique()->one();
        if ($entry === null || ElementHelper::isDraftOrRevision($entry) || $entry->getFieldLayout()?->getFieldByHandle($field->handle) === null) {
            return [null, null];
        }

        return [$entry, $field];
    }

    private static function encoded(Entry $entry, BuilderField $field): ?string
    {
        $value = $entry->getFieldValue($field->handle);
        $tree = $value instanceof \BisonDigital\VariflowBuilder\Craft\fields\PageValue ? $value->tree : null;

        return $tree === null || PageTree::sections($tree) === [] ? null : PageTree::encode($tree);
    }
}
