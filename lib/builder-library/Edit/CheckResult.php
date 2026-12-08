<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Edit;

use BisonDigital\VariflowBuilder\Library\Parts\Issue;
use BisonDigital\VariflowBuilder\Library\Parts\Part;

/** What DraftCheck found: the draft's own issues, the ones it causes elsewhere, and the part as read. */
final class CheckResult
{
    /**
     * @param list<Issue> $own
     * @param list<Issue> $introduced
     */
    public function __construct(
        public readonly PartSource $draft,
        public readonly array $own,
        public readonly array $introduced,
        public readonly ?Part $part = null,
    ) {
    }

    /** Errors anywhere stop a save. */
    public function blocks(): bool
    {
        return $this->errors() !== [];
    }

    /** @return list<Issue> */
    public function errors(): array
    {
        return array_values(array_filter([...$this->own, ...$this->introduced], fn (Issue $i) => $i->isError()));
    }

    /** @return list<Issue> */
    public function warnings(): array
    {
        return array_values(array_filter([...$this->own, ...$this->introduced], fn (Issue $i) => ! $i->isError()));
    }

    /** "No problems", "2 errors, 1 warning". */
    public function headline(): string
    {
        $e = count($this->errors());
        $w = count($this->warnings());
        if ($e === 0 && $w === 0) {
            return 'No problems.';
        }
        $out = [];
        if ($e > 0) {
            $out[] = $e . ' error' . ($e === 1 ? '' : 's');
        }
        if ($w > 0) {
            $out[] = $w . ' warning' . ($w === 1 ? '' : 's');
        }

        return implode(', ', $out) . '.';
    }

    /**
     * For the edit screen's Check: each issue with which of the draft's files it's in
     * ("json", "html", or null for another file) so the screen can jump to the line.
     *
     * @return array{ok: bool, blocks: bool, headline: string, issues: list<array<string, mixed>>, part: ?array<string, mixed>}
     */
    public function toArray(): array
    {
        $issues = [];
        foreach ([...$this->own, ...$this->introduced] as $i) {
            $issues[] = $i->toArray() + [
                'tab' => $i->file === $this->draft->jsonFile() ? 'json' : ($i->file === $this->draft->htmlFile() ? 'html' : null),
                'elsewhere' => ! in_array($i, $this->own, true),
            ];
        }

        return [
            'ok' => $this->errors() === [] && $this->warnings() === [],
            'blocks' => $this->blocks(),
            'headline' => $this->headline(),
            'issues' => $issues,
            'part' => $this->part === null ? null : PartSummary::of($this->part),
        ];
    }
}
