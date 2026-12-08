<?php

namespace BisonDigital\VariflowBuilder\Craft\editor;

use BisonDigital\VariflowBuilder\Library\Editor\EntryAccess;
use BisonDigital\VariflowBuilder\Library\Editor\EntryCatalog;
use BisonDigital\VariflowBuilder\Library\Editor\EntrySearch;
use Craft;
use craft\elements\Entry;
use craft\elements\User;

/**
 * The entry picker's entries in Craft, in EE's words: a channel is a section (by handle), "open"
 * an entry that's enabled (for the site), anything else "closed"; scheduled and expired come from
 * the dates, as in EE. Canonical entries only: never drafts or revisions.
 */
final class CraftEntryCatalog implements EntryCatalog
{
    public function find(array $ids): array
    {
        $ids = array_values(array_filter($ids, static fn ($id) => is_int($id) && $id > 0));
        if ($ids === []) {
            return [];
        }
        $out = [];
        foreach (Entry::find()->id($ids)->siteId('*')->unique()->status(null)->all() as $entry) {
            $out[(int) $entry->id] = self::fact($entry);
        }

        return $out;
    }

    public function search(EntrySearch $s): array
    {
        if ($s->channels === [] || $s->statuses === []) {
            return ['rows' => [], 'total' => 0];
        }
        $sections = [];
        foreach ($s->channels as $handle) {
            $section = Craft::$app->getEntries()->getSectionByHandle($handle);
            if ($section !== null) {
                $sections[$handle] = (int) $section->id;
            }
        }
        if ($sections === []) {
            return ['rows' => [], 'total' => 0];
        }
        $wanted = array_map('strtolower', $s->statuses);
        $status = [];
        if (in_array('open', $wanted, true)) {
            // Scheduled and expired entries are "open" in EE; the picker says why they don't show.
            array_push($status, Entry::STATUS_LIVE, Entry::STATUS_PENDING, Entry::STATUS_EXPIRED);
        }
        if (in_array('closed', $wanted, true)) {
            $status[] = Entry::STATUS_DISABLED;
        }
        if ($status === []) {
            return ['rows' => [], 'total' => 0];
        }
        $query = static function () use ($s, $sections, $status) {
            $q = Entry::find()->siteId($s->siteId)->sectionId(array_values($sections))->status($status);
            if ($s->text !== '') {
                $q->title('*' . addcslashes($s->text, '*,') . '*');
            }
            $own = array_values(array_intersect_key($sections, array_flip($s->ownOnly)));
            if ($own !== []) {
                // In sections where they may not see others' entries, only their own.
                $others = array_values(array_diff($sections, $own));
                $q->andWhere(['or', ['entries.sectionId' => $others ?: [0]], ['exists', (new \craft\db\Query())->from('{{%entries_authors}} ea')->where('[[ea.entryId]] = [[entries.id]]')->andWhere(['ea.authorId' => $s->memberId])]]);
            }

            return $q;
        };
        $total = (int) $query()->count();
        $rows = [];
        foreach ($query()->orderBy(['postDate' => SORT_DESC, 'elements.id' => SORT_DESC])->offset($s->offset)->limit($s->limit)->all() as $entry) {
            $rows[] = self::fact($entry);
        }

        return ['rows' => $rows, 'total' => $total];
    }

    /** What the member may see, as Craft's entry index decides (viewEntries, viewPeerEntries). */
    public static function access(int $siteId, ?User $user = null): EntryAccess
    {
        $user ??= Craft::$app->getUser()->getIdentity();
        $id = (int) ($user?->id ?? 0);
        if ($user?->admin) {
            return EntryAccess::everything($id);
        }
        $names = [];
        $own = [];
        foreach (Craft::$app->getEntries()->getAllSections() as $section) {
            if ($user === null || ! $user->can('viewEntries:' . $section->uid)) {
                continue;
            }
            $names[] = (string) $section->handle;
            if (! $user->can('viewPeerEntries:' . $section->uid)) {
                $own[] = (string) $section->handle;
            }
        }

        return new EntryAccess($names, $own, $id);
    }

    /** @return array{id: int, site: int, channel: string, status: string, date: int, expires: int, title: string, author: int} */
    private static function fact(Entry $entry): array
    {
        return [
            'id' => (int) $entry->id,
            'site' => (int) $entry->siteId,
            'channel' => (string) $entry->getSection()?->handle,
            'status' => $entry->enabled && $entry->getEnabledForSite() ? 'open' : 'closed',
            'date' => (int) $entry->postDate?->getTimestamp(),
            'expires' => (int) $entry->expiryDate?->getTimestamp(),
            'title' => (string) $entry->title,
            'author' => (int) ($entry->getAuthorId() ?? 0),
        ];
    }
}
