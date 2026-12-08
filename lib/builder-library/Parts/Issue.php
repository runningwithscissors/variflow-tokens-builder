<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Parts;

/**
 * One problem with a part: an error (verify fails) or a warning (fails with --strict). `file` is
 * relative to the site's _sections folder ("hero.section.json", "patterns/x.pattern.json"), or
 * null for a problem with the site as a whole (no grid in the live build). `line` is the JSON
 * line (or the partial's line, for a partial's problem).
 */
final class Issue
{
    public const ERROR = 'error';
    public const WARNING = 'warning';

    public function __construct(
        public readonly string $severity,
        public readonly string $code,
        public readonly string $message,
        public readonly ?string $file = null,
        public readonly ?int $line = null,
        public readonly string $pointer = '',
    ) {
    }

    public static function error(string $code, string $message, ?string $file = null, ?int $line = null, string $pointer = ''): self
    {
        return new self(self::ERROR, $code, $message, $file, $line, $pointer);
    }

    public static function warning(string $code, string $message, ?string $file = null, ?int $line = null, string $pointer = ''): self
    {
        return new self(self::WARNING, $code, $message, $file, $line, $pointer);
    }

    public function isError(): bool
    {
        return $this->severity === self::ERROR;
    }

    /** "hero.section.json:14", "hero.section.json" or "" */
    public function where(): string
    {
        if ($this->file === null) {
            return '';
        }

        return $this->line === null ? $this->file : $this->file . ':' . $this->line;
    }

    /** @return array{severity: string, code: string, message: string, file: ?string, line: ?int, pointer: string} */
    public function toArray(): array
    {
        return [
            'severity' => $this->severity,
            'code' => $this->code,
            'message' => $this->message,
            'file' => $this->file,
            'line' => $this->line,
            'pointer' => $this->pointer,
        ];
    }
}
