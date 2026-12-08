<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Parts;

use BisonDigital\VariflowBuilder\Library\Json\LineMap;

/** Collects issues for one file, turning JSON pointers into lines. */
final class IssueSink
{
    /** @var list<Issue> */
    public array $issues = [];

    public function __construct(public readonly string $file, private readonly ?LineMap $lines = null)
    {
    }

    public function error(string $code, string $pointer, string $message): void
    {
        $this->issues[] = Issue::error($code, $message, $this->file, $this->lines?->nearest($pointer), $pointer);
    }

    public function warning(string $code, string $pointer, string $message): void
    {
        $this->issues[] = Issue::warning($code, $message, $this->file, $this->lines?->nearest($pointer), $pointer);
    }

    public function hasErrors(): bool
    {
        foreach ($this->issues as $issue) {
            if ($issue->isError()) {
                return true;
            }
        }

        return false;
    }
}
