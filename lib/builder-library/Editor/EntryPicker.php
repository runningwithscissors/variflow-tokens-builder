<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Editor;

use BisonDigital\VariflowBuilder\Library\Parts\Field;
use BisonDigital\VariflowBuilder\Library\Parts\Picks;

/**
 * B5.5: the editor's entries endpoint (editor/entries): an entries field's search panel and its
 * picked rows.
 *
 *   search   entries on this site, in the field's channels (one of them when the editor filters
 *            by channel) and statuses, that the member may see, whose title holds the text;
 *            PER_PAGE at a time, newest first
 *   resolve  picked IDs → rows: title, channel, status and date when the entry is available;
 *            otherwise only why ("deleted", "site", "hidden", "channel", "status", "scheduled",
 *            "expired"; "status" also says which). An unavailable entry's title isn't shown: it's
 *            outside what the field (or the member) may show. Except a switched-off pick
 *            (closed, scheduled, expired: Picks::SWITCHED_OFF) the member may see: its row comes
 *            back with "off": true, so the editor names it ("Not shown while it's closed").
 *
 * The field comes from the part schema on the server, never from the request, so the request
 * can't widen the channels or statuses; rows from the catalog are checked again here.
 */
final class EntryPicker
{
    public const PER_PAGE = 20;

    /** A search's text is cut to this many characters. */
    public const MAX_TEXT = 100;

    /**
     * @param \Closure(string): string $channelLabel a channel's title by its short name
     */
    public function __construct(
        private readonly EntryCatalog $catalog,
        private readonly int $siteId,
        private readonly EntryAccess $access,
        private readonly \Closure $channelLabel,
        private readonly ?int $now = null,
    ) {
    }

    /**
     * @return array{entries: list<array<string, mixed>>, page: int, pages: int, total: int, perPage: int, channels: list<array{name: string, label: string}>}
     */
    public function search(Field $field, string $text, ?string $channel, int $page): array
    {
        $this->assertEntries($field);
        $allowed = array_values(array_filter(Picks::channels($field), fn (string $c) => $this->access->seesChannel($c)));
        $channels = $channel === null || $channel === '' ? $allowed : array_values(array_intersect($allowed, [$channel]));
        if ($channel !== null && $channel !== '' && ! in_array($channel, Picks::channels($field), true)) {
            throw new \InvalidArgumentException(sprintf('%s picks from %s, not %s.', $field->label, implode(', ', Picks::channels($field)), $channel));
        }
        $page = max(1, $page);
        $text = mb_substr(trim($text), 0, self::MAX_TEXT);
        $result = ['rows' => [], 'total' => 0];
        if ($channels !== []) {
            $result = $this->catalog->search(new EntrySearch($this->siteId, $channels, Picks::statuses($field), $text, array_values(array_intersect($this->access->ownOnly, $channels)), $this->access->memberId, ($page - 1) * self::PER_PAGE, self::PER_PAGE));
        }
        $entries = [];
        foreach ($result['rows'] as $fact) {
            // The catalog's rows, checked again: this site, the field's channels and statuses, visible.
            if ((int) $fact['site'] !== $this->siteId || ! in_array((string) $fact['channel'], $channels, true) || ! in_array(strtolower((string) $fact['status']), array_map('strtolower', Picks::statuses($field)), true) || ! $this->access->sees($fact)) {
                continue;
            }
            $entries[] = $this->row($fact);
        }
        $total = (int) $result['total'];

        return [
            'entries' => $entries,
            'page' => $page,
            'pages' => max(1, (int) ceil($total / self::PER_PAGE)),
            'total' => $total,
            'perPage' => self::PER_PAGE,
            'channels' => array_map(fn (string $c) => ['name' => $c, 'label' => ($this->channelLabel)($c)], $allowed),
        ];
    }

    /**
     * @param list<mixed> $ids
     * @return array{entries: array<string, array<string, mixed>>}
     */
    public function resolve(Field $field, array $ids): array
    {
        $this->assertEntries($field);
        $ids = array_slice(Picks::ids($ids), 0, 200);
        $facts = $ids === [] ? [] : $this->catalog->find($ids);
        $now = $this->now ?? time();
        $out = [];
        foreach ($ids as $id) {
            $fact = $facts[$id] ?? null;
            $why = Picks::why($fact, $field, $this->siteId, $now);
            // Another site's entries, and those the member may not see, say only that.
            if ($fact !== null && $why !== Picks::DELETED && $why !== Picks::SITE && ! $this->access->sees($fact)) {
                $why = 'hidden';
            }
            if ($why === null) {
                $out[(string) $id] = $this->row($fact) + ['available' => true];
                continue;
            }
            if ($fact !== null && Picks::switchedOff($why)) {
                $out[(string) $id] = $this->row($fact) + ['available' => false, 'why' => $why, 'off' => true];
                continue;
            }
            $out[(string) $id] = ['id' => $id, 'available' => false, 'why' => $why]
                + ($why === Picks::STATUS ? ['status' => (string) $fact['status']] : [])
                + ($why === Picks::CHANNEL ? ['channels' => array_map(fn (string $c) => ($this->channelLabel)($c), Picks::channels($field))] : []);
        }

        return ['entries' => $out];
    }

    /** @param array{id: int, channel: string, status: string, date: int, title: string} $fact @return array<string, mixed> */
    private function row(array $fact): array
    {
        return [
            'id' => (int) $fact['id'],
            'title' => (string) $fact['title'],
            'channel' => (string) $fact['channel'],
            'channelLabel' => ($this->channelLabel)((string) $fact['channel']),
            'status' => (string) $fact['status'],
            'date' => (int) $fact['date'],
        ];
    }

    private function assertEntries(Field $field): void
    {
        if ($field->type !== 'entries') {
            throw new \InvalidArgumentException(sprintf('%s isn\'t an entries field.', $field->name));
        }
    }
}
