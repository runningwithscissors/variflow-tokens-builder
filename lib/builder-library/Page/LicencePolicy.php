<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Page;

use BisonDigital\VariflowBuilder\Library\Parts\Issue;

/**
 * Builder's licence policy: what stops after the 14-day trial. ONE place; change AFTER_TRIAL to
 * change it.
 *
 * The state comes from the house LicenseGrace (Service/LicenseGrace.php, via Service/Licence.php):
 *
 *   licensed   a dev host, a licensed domain, or any EE status not on the blocklist: everything
 *   grace      14 days from the first unlicensed sighting on a production host: everything, with
 *              a countdown banner for members who can act
 *   lapsed     the 14 days are spent: what AFTER_TRIAL says
 *
 * AFTER_TRIAL = COMPOSITION ("composition locks", the recommendation): an unlicensed site behaves
 * as if every section were a LOCKED copy of itself.
 *
 *   still works   editing field values (text, links, images, picked entries) and query control
 *                 values, and saving them: fixing a typo or a price is never blocked; the front
 *                 end, template tags, Live Preview, every CP page, verify and usage
 *   stops         adding, moving, duplicating or removing sections, layouts, columns or
 *                 components; changing a layout's preset, spans or phone order; changing looks,
 *                 variants, appearance and tokens; detaching a copy; Save as pattern; Builder ›
 *                 Patterns edits; variflow:builder:export-pattern; the start prompt's inserts;
 *                 editing parts in Builder › Parts
 *
 * The server is the authority: PageValidator refuses a save that changes anything but field
 * values (LockRules::composition(), integrity code CODE), the insert and save-pattern endpoints
 * refuse, and the editor hides what they'd refuse. AFTER_TRIAL = NOTICE makes lapsed behave like
 * grace (a notice only).
 */
final class LicencePolicy
{
    public const LICENSED = 'licensed';
    public const GRACE = 'grace';
    public const LAPSED = 'lapsed';
    public const STATES = [self::LICENSED, self::GRACE, self::LAPSED];

    /** After the trial: page layout locks (the recommendation). */
    public const COMPOSITION = 'composition';
    /** After the trial: a notice only. */
    public const NOTICE = 'notice';

    /** What stops after the trial. */
    public const AFTER_TRIAL = self::COMPOSITION;

    /** The integrity code for a change the policy refuses (SavePolicy: always refused). */
    public const CODE = 'license_lapsed';

    public readonly string $state;

    public function __construct(string $state = self::LICENSED, private readonly string $afterTrial = self::AFTER_TRIAL)
    {
        $this->state = in_array($state, self::STATES, true) ? $state : self::GRACE;
    }

    public static function licensed(): self
    {
        return new self(self::LICENSED);
    }

    /**
     * Actions outside the page's own save that change composition, refused with CODE after the
     * trial: the editor's insert endpoint (the Library, the start prompt), Save as pattern,
     * Builder › Patterns edits, variflow:builder:export-pattern, and editing parts in the control
     * panel (Builder › Parts › Edit, New part, Delete).
     */
    public const ACTIONS = ['insert', 'save_pattern', 'pattern_edit', 'export_pattern', 'part_edit'];

    /** What a refused action says (the CLI's and the endpoints' fallback; the CP uses its language file). */
    public const MESSAGE = 'Builder\'s licence has lapsed, so page layout is locked. Text and images can still be edited.';

    /** Is page composition locked (the trial is over and the policy locks it)? */
    public function locksComposition(): bool
    {
        return $this->state === self::LAPSED && $this->afterTrial === self::COMPOSITION;
    }

    /** Does the policy refuse this action (one of ACTIONS) now? */
    public function refuses(string $action): bool
    {
        return $this->locksComposition() && in_array($action, self::ACTIONS, true);
    }

    /** The refusal as an issue (code CODE), or null when the action may run. */
    public function refusal(string $action, string $message = self::MESSAGE): ?Issue
    {
        return $this->refuses($action) ? Issue::error(self::CODE, $message) : null;
    }
}
