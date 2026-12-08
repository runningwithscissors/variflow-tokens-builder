<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Verify;

use BisonDigital\VariflowBuilder\Library\Parts\Issue;
use BisonDigital\VariflowBuilder\Library\Parts\Part;
use BisonDigital\VariflowBuilder\Library\Parts\PartSet;

/**
 * What variflow:builder:verify (and the CP's Parts page) found for one site. Exit codes as
 * variflow:verify's: 0 clean, 1 problems (errors, or warnings with --strict), 2 can't run.
 */
final class VerifyResult
{
    public const EXIT_OK = 0;
    public const EXIT_PROBLEMS = 1;
    public const EXIT_CANT_RUN = 2;

    /** @param list<string> $notes */
    public function __construct(
        public readonly int $siteId,
        public readonly string $site,
        public readonly ?PartSet $parts,
        public readonly ?string $cantRun = null,
        public readonly array $notes = [],
    ) {
    }

    public static function cantRun(int $siteId, string $site, string $why): self
    {
        return new self($siteId, $site, null, $why);
    }

    /** @return list<Issue> */
    public function issues(): array
    {
        return $this->parts?->issues ?? [];
    }

    /** @return list<Issue> */
    public function errors(): array
    {
        return array_values(array_filter($this->issues(), fn (Issue $i) => $i->isError()));
    }

    /** @return list<Issue> */
    public function warnings(): array
    {
        return array_values(array_filter($this->issues(), fn (Issue $i) => ! $i->isError()));
    }

    /** @return list<Issue> issues for a part's schema ("hero.section.json") and its partial */
    public function issuesFor(string $file): array
    {
        // The partial beside it, whichever syntax: hero.section.html (EE) or .twig (Craft).
        $stem = substr($file, 0, -5);

        return array_values(array_filter($this->issues(), fn (Issue $i) => $i->file === $file || $i->file === $stem . '.html' || $i->file === $stem . '.twig'));
    }

    public function exitCode(bool $strict = false): int
    {
        if ($this->cantRun !== null) {
            return self::EXIT_CANT_RUN;
        }
        if ($this->errors() !== [] || ($strict && $this->warnings() !== [])) {
            return self::EXIT_PROBLEMS;
        }

        return self::EXIT_OK;
    }

    /** One line: "No problems in 14 parts." / "2 errors, 1 warning in 14 parts." */
    public function headline(bool $strict = false): string
    {
        if ($this->cantRun !== null) {
            return 'Can\'t verify: ' . $this->cantRun;
        }
        $parts = count($this->parts?->parts ?? []);
        $e = count($this->errors());
        $w = count($this->warnings());
        $n = sprintf('%d part%s', $parts, $parts === 1 ? '' : 's');
        if ($e === 0 && $w === 0) {
            return $this->parts?->exists === false ? 'No parts folder; nothing to verify.' : "No problems in {$n}.";
        }
        $bits = [];
        if ($e > 0) {
            $bits[] = sprintf('%d error%s', $e, $e === 1 ? '' : 's');
        }
        if ($w > 0) {
            $bits[] = sprintf('%d warning%s', $w, $w === 1 ? '' : 's') . ($strict ? ' (failing: --strict)' : '');
        }

        return implode(', ', $bits) . " in {$n}.";
    }

    /** @return array<string, mixed> the --json shape (docs/VERIFY.md) */
    public function toArray(bool $strict = false): array
    {
        $parts = $this->parts?->parts ?? [];
        $count = fn (string $kind) => count(array_filter($parts, fn (Part $p) => $p->kind() === $kind));

        return [
            'site' => $this->site,
            'siteId' => $this->siteId,
            'folder' => $this->parts?->folder,
            'ok' => $this->exitCode($strict) === self::EXIT_OK,
            'exitCode' => $this->exitCode($strict),
            'strict' => $strict,
            'cantRun' => $this->cantRun,
            'summary' => [
                'sections' => $count(Part::SECTION),
                'components' => $count(Part::COMPONENT),
                'patterns' => $count(Part::PATTERN),
                'errors' => count($this->errors()),
                'warnings' => count($this->warnings()),
            ],
            'parts' => array_map(fn (Part $p) => array_diff_key($p->toArray(), ['tree' => true]) + ['issues' => count($this->issuesFor($p->file))], $parts),
            'issues' => array_map(fn (Issue $i) => $i->toArray(), $this->issues()),
            'notes' => array_merge($this->parts?->notes ?? [], $this->notes),
        ];
    }
}
