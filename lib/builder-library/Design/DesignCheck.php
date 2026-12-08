<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Design;

use BisonDigital\VariflowBuilder\Library\Parts\Issue;

/**
 * D2: whether a new design.json may be saved over the current one. It may not when it has errors
 * (DesignFile's, the same verify reports), or when it removes a scheme, style, value or motion
 * preset that pages still use (those pages are named, so an editor can change them first).
 * Warnings are listed but never block.
 */
final class DesignCheck
{
    /**
     * @param list<Issue>                                             $errors
     * @param list<Issue>                                             $warnings
     * @param list<array{entry_id: int, title: string, refs: list<string>}> $used
     */
    private function __construct(
        public readonly DesignFile $file,
        public readonly array $errors,
        public readonly array $warnings,
        public readonly array $used,
    ) {
    }

    /**
     * @param string|null $current the file as it is now (null: there's none)
     * @param iterable<array{entry_id: int, title: string, data: string}> $rows the site's page trees
     */
    public static function run(string $next, ?string $current, iterable $rows): self
    {
        $file = DesignFile::read($next);
        $errors = array_values(array_filter($file->issues, fn (Issue $i) => $i->isError()));
        $warnings = array_values(array_filter($file->issues, fn (Issue $i) => ! $i->isError()));
        $used = [];
        if ($errors === []) {
            $removed = DesignRefs::removed(DesignFile::read($current), $file);
            $used = DesignUsage::pages($rows, $removed);
        }

        return new self($file, $errors, $warnings, $used);
    }

    public function blocks(): bool
    {
        return $this->errors !== [] || $this->used !== [];
    }

    /** For the Design page: errors and warnings with their lines, and the pages in the way. @return array<string, mixed> */
    public function toArray(): array
    {
        $issue = fn (Issue $i) => ['code' => $i->code, 'message' => $i->message, 'line' => $i->line, 'pointer' => $i->pointer];

        return [
            'ok' => ! $this->blocks(),
            'errors' => array_map($issue, $this->errors),
            'warnings' => array_map($issue, $this->warnings),
            'used' => $this->used,
        ];
    }
}
