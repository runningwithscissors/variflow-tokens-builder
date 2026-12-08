<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Parts;

/**
 * B5.5: an entries field's picks. The stored value is a list of entry IDs in the editor's order
 * ([12, 48, 7]); nothing else (no titles, no URLs), so a renamed or moved entry stays picked.
 *
 * An entry is available when it's on the page's site, in one of the field's channels and
 * statuses, published (its entry date not in the future) and not expired. why() says which of
 * those it fails, from the entry's facts (ContentLookup::entryFacts(): site, channel, status,
 * date, expires), or "deleted" when it has none. The renderer leaves every unavailable pick out.
 *
 * A pick that's closed (any status the field doesn't show), scheduled or expired is switched off:
 * someone turned it off on purpose, and it comes back on its own when the entry is reopened. It is
 * not a page problem, so saving never stops on it and Fix doesn't remove it. A pick that's
 * deleted, on another site or outside the field's channels can't come back by itself: that one is
 * a content problem (entry_unavailable).
 */
final class Picks
{
    public const DELETED = 'deleted';
    public const SITE = 'site';
    public const CHANNEL = 'channel';
    public const STATUS = 'status';
    public const SCHEDULED = 'scheduled';
    public const EXPIRED = 'expired';

    /** Reasons that only switch a pick off (see the class comment): never a page problem. */
    public const SWITCHED_OFF = [self::STATUS, self::SCHEDULED, self::EXPIRED];

    /** Is this reason (from why()) one that only switches the pick off? */
    public static function switchedOff(?string $why): bool
    {
        return in_array($why, self::SWITCHED_OFF, true);
    }

    /** The IDs of a well-formed value (positive whole numbers, each once), in order; [] otherwise. @return list<int> */
    public static function ids(mixed $value): array
    {
        if (! is_array($value) || ! array_is_list($value)) {
            return [];
        }
        $out = [];
        foreach ($value as $v) {
            if (is_int($v) && $v > 0 && ! in_array($v, $out, true)) {
                $out[] = $v;
            }
        }

        return $out;
    }

    /** Why $value can't be stored in an entries field (its shape: IDs, duplicates), or null. */
    public static function shapeProblem(Field $field, mixed $value): ?string
    {
        if (! is_array($value) || ! array_is_list($value)) {
            return sprintf('%s is a list of entry IDs ([12, 48]).', $field->name);
        }
        $seen = [];
        foreach ($value as $v) {
            if (! is_int($v) || $v < 1) {
                return sprintf('%s is a list of entry IDs: whole numbers above 0 (%s isn\'t one).', $field->name, is_scalar($v) ? json_encode($v) : gettype($v));
            }
            if (isset($seen[$v])) {
                return sprintf('%s picks entry %d twice.', $field->name, $v);
            }
            $seen[$v] = true;
        }

        return null;
    }

    /** Why a well-formed value has too few or too many picks (min and max), or null. */
    public static function countProblem(Field $field, mixed $value): ?string
    {
        $n = is_array($value) ? count($value) : 0;
        $min = (int) ($field->options['min'] ?? 0);
        $max = (int) ($field->options['max'] ?? Schema::ENTRIES_MAX);
        if ($n > $max) {
            return sprintf('%s picks %d entries; the most is %d.', $field->name, $n, $max);
        }
        if ($n < $min) {
            return sprintf('%s picks %d entr%s; it needs at least %d.', $field->name, $n, $n === 1 ? 'y' : 'ies', $min);
        }

        return null;
    }

    /** @return list<string> */
    public static function channels(Field $field): array
    {
        return array_values(array_map('strval', (array) ($field->options['channels'] ?? [])));
    }

    /** @return list<string> */
    public static function statuses(Field $field): array
    {
        $s = array_values(array_map('strval', (array) ($field->options['status'] ?? ['open'])));

        return $s === [] ? ['open'] : $s;
    }

    public static function max(Field $field): int
    {
        return (int) ($field->options['max'] ?? Schema::ENTRIES_MAX);
    }

    /** @return array<string, string> variable name => custom field short name */
    public static function mapped(Field $field): array
    {
        return (array) ($field->options['fields'] ?? []);
    }

    /**
     * Why an entry isn't available to this field on this site, or null when it is.
     *
     * @param array{site: int, channel: string, status: string, date: int, expires: int}|null $fact
     */
    public static function why(?array $fact, Field $field, int $siteId, int $now): ?string
    {
        if ($fact === null) {
            return self::DELETED;
        }
        if ((int) $fact['site'] !== $siteId) {
            return self::SITE;
        }
        if (! in_array((string) $fact['channel'], self::channels($field), true)) {
            return self::CHANNEL;
        }
        if (! in_array(strtolower((string) $fact['status']), array_map('strtolower', self::statuses($field)), true)) {
            return self::STATUS;
        }
        if ((int) $fact['date'] > $now) {
            return self::SCHEDULED;
        }
        if ((int) $fact['expires'] > 0 && (int) $fact['expires'] <= $now) {
            return self::EXPIRED;
        }

        return null;
    }

    /** The problem's words for entry_unavailable. @param array{status?: string}|null $fact */
    public static function message(Field $field, int $id, string $why, ?array $fact = null): string
    {
        $what = match ($why) {
            self::DELETED => 'has been deleted',
            self::SITE => 'is on another site',
            self::CHANNEL => sprintf('isn\'t in %s', implode(' or ', self::channels($field))),
            self::STATUS => sprintf('is %s (%s shows %s entries)', strtolower((string) ($fact['status'] ?? 'closed')), $field->name, implode(' or ', self::statuses($field))),
            self::SCHEDULED => 'isn\'t published yet (its entry date is in the future)',
            self::EXPIRED => 'has expired',
            default => 'isn\'t available',
        };

        return sprintf('Entry %d %s, so it isn\'t shown.', $id, $what);
    }
}
