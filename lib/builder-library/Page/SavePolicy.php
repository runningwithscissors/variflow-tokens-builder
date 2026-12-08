<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Page;

use BisonDigital\VariflowBuilder\Library\Parts\Issue;

/**
 * B5: what a save does with the page's problems (PageValidator's issues), by the field's "When the
 * page has problems" setting (FieldSettings::$problems) and the entry's status.
 *
 * Problems come in two kinds:
 *
 *   content    the page is unfinished, and renders anyway (an empty required field renders an
 *              empty element or nothing; a query limit is clamped; a missing category matches
 *              nothing): CONTENT_CODES. These follow the setting.
 *   integrity  anything else: the tree's shape (malformed JSON, unknown keys such as HTML put in
 *              the tree, wrong value types, unknown parts), free styling values and tokens the
 *              live build doesn't have, layouts the grid can't hold, ids, the field's rules for
 *              what editors may add, and the lock rules. Always refused: they could break
 *              rendering or token safety, and the editor never makes them (only tampering, or a
 *              site whose parts or tokens changed underneath the page).
 *
 * The modes:
 *
 *   refuse   any problem refuses the save (B0–B5's behaviour; the default)
 *   drafts   content problems are allowed unless the entry is published (its status is "open",
 *            or a status called "published")
 *   warn     content problems never refuse; the save goes through with a notice
 *
 * $config['variflow_builder_save_with_problems'] = 'y' makes every Builder field "warn" (for dev
 * environments, where page structure and templates change under the content).
 */
final class SavePolicy
{
    public const REFUSE = 'refuse';
    public const DRAFTS = 'drafts';
    public const WARN = 'warn';
    public const MODES = [self::REFUSE, self::DRAFTS, self::WARN];

    public const CONTENT = 'content';
    public const INTEGRITY = 'integrity';

    /**
     * The content problems' codes; every other code is integrity.
     *
     *   required          a required field is empty
     *   children_count    a container holds fewer (or more) items than its schema asks for
     *   too_long          text over its field's maxLength
     *   out_of_range      a number outside its field's min/max
     *   limit_range       a query control's limit outside 1…maxLimit
     *   category_missing  a query control's category isn't in its group (any more)
     *   too_narrow        a component in a column narrower than its minSpan (fit)
     *   entries_count     B5.5: an entries field picks fewer than its min or more than its max
     *   entry_unavailable B5.5: a picked entry is deleted, or in another channel or site (the
     *                     page renders without it). A closed, scheduled or expired pick is only
     *                     switched off, and no problem at all (Picks::SWITCHED_OFF).
     *   empty_section     B6a: a section with nothing in it (it renders as its empty shell)
     *   component_not_allowed, layout_not_allowed
     *                     B7: a part the field's settings no longer allow, on the page from before
     *                     (it renders as it did; the editor offers Remove). One that's new in this
     *                     save is new_component_not_allowed / new_layout_not_allowed: integrity.
     *   limit_exceeded, sections_exceeded
     *                     B9: past the field's per-page limits, on the page from before (it renders
     *                     as it did; the editor offers Remove). A new one is new_limit_exceeded /
     *                     new_sections_exceeded: integrity.
     *   motion_missing    M3: an entrance or hover preset the live build doesn't have (or not of
     *                     that kind): the page renders without it.
     */
    public const CONTENT_CODES = ['required', 'children_count', 'too_long', 'out_of_range', 'limit_range', 'category_missing', 'too_narrow', 'entries_count', 'entry_unavailable', 'empty_section', 'component_not_allowed', 'layout_not_allowed', 'limit_exceeded', 'sections_exceeded', 'motion_missing'];

    /** How many problems a notice names before "and N more". */
    public const NOTICE_LIMIT = 5;

    public static function kind(string $code): string
    {
        return in_array($code, self::CONTENT_CODES, true) ? self::CONTENT : self::INTEGRITY;
    }

    /** The field's mode, or "warn" when the site says so ($config['variflow_builder_save_with_problems']). */
    public static function mode(FieldSettings $settings, mixed $siteOverride = null): string
    {
        return $siteOverride === 'y' || $siteOverride === true ? self::WARN : $settings->problems;
    }

    /** Is an entry with this status published? Unknown (null): yes, so nothing slips through. */
    public static function published(?string $status): bool
    {
        if ($status === null) {
            return true;
        }
        $s = strtolower(trim($status));

        return $s === 'open' || $s === 'published';
    }

    /**
     * Which problems refuse the save, and which it goes through with.
     *
     * @param list<Issue> $issues
     * @return array{refuse: list<Issue>, allow: list<Issue>}
     */
    public static function decide(array $issues, string $mode, ?string $status): array
    {
        $contentOk = $mode === self::WARN || ($mode === self::DRAFTS && ! self::published($status));
        $out = ['refuse' => [], 'allow' => []];
        foreach ($issues as $issue) {
            $out[$contentOk && self::kind($issue->code) === self::CONTENT ? 'allow' : 'refuse'][] = $issue;
        }

        return $out;
    }

    /** "Saved with 3 problems", or "Page: saved with 1 problem" with the field's label. */
    public static function title(int $n, string $label = ''): string
    {
        return sprintf('%s with %d problem%s', $label === '' ? 'Saved' : $label . ': saved', $n, $n === 1 ? '' : 's');
    }

    /**
     * The publish form's notice after a save that went through with problems: "Saved with 3
     * problems: Section 2 (Section) › … › Heading › fields text: Text (text) is required.; …".
     * Plain text (the caller escapes it).
     *
     * @param list<Issue> $issues
     */
    public static function notice(array $issues, string $label = ''): string
    {
        $n = count($issues);
        $head = self::title($n, $label);
        $names = array_map(fn (Issue $i) => rtrim($i->message, '.'), array_slice($issues, 0, self::NOTICE_LIMIT));
        $more = $n > self::NOTICE_LIMIT ? sprintf('; and %d more', $n - self::NOTICE_LIMIT) : '';

        return $head . ': ' . implode('; ', $names) . $more . '.';
    }
}
