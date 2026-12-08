<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Editor;

/**
 * B5.5: which entries a member may see in the picker, as EE's own entry list decides: entries in
 * the channels assigned to their role (all for a super admin), and in a channel where they may
 * not edit others' entries, only their own.
 */
final class EntryAccess
{
    /**
     * @param list<string>|null $channels channel short names they may see; null: every channel
     * @param list<string>      $ownOnly  channels where they see only their own entries
     */
    public function __construct(
        public readonly ?array $channels,
        public readonly array $ownOnly,
        public readonly int $memberId,
    ) {
    }

    public static function everything(int $memberId = 1): self
    {
        return new self(null, [], $memberId);
    }

    public function seesChannel(string $channel): bool
    {
        return $this->channels === null || in_array($channel, $this->channels, true);
    }

    /** @param array{channel: string, author: int} $fact */
    public function sees(array $fact): bool
    {
        return $this->seesChannel((string) $fact['channel']) && (! in_array((string) $fact['channel'], $this->ownOnly, true) || (int) $fact['author'] === $this->memberId);
    }
}
