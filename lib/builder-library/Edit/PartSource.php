<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Edit;

use BisonDigital\VariflowBuilder\Library\Parts\Part;

/**
 * A section's or component's two files as text: its schema (<name>.<kind>.json) and its partial
 * (<name>.<kind>.html in EE; .twig in Craft: $ext, PartialSyntax::$ext). Either is null when the file isn't there; both null is a part that
 * doesn't exist (yet, or any more). The hash names one exact pair, so a save can tell whether the
 * files changed on disk since the editor opened them.
 */
final class PartSource
{
    /** The hash of a part with neither file. */
    public const NONE = 'none';
    /** Builder › Design's file (design.json), kept in the same revision history as parts. */
    public const DESIGN = 'design';

    public function __construct(
        public readonly string $kind,
        public readonly string $name,
        public readonly ?string $json,
        public readonly ?string $html,
        public readonly string $ext = 'html',
    ) {
        if (! PartFiles::validKind($kind) && $kind !== self::DESIGN) {
            throw new \InvalidArgumentException(sprintf('"%s" isn\'t a part kind you can edit: section or component.', $kind));
        }
        if (! PartFiles::validName($name)) {
            throw new \InvalidArgumentException(sprintf('"%s" isn\'t a part name: lowercase letters, digits and underscores, starting with a letter.', $name));
        }
    }

    public function exists(): bool
    {
        return $this->json !== null || $this->html !== null;
    }

    public function hash(): string
    {
        return self::hashOf($this->json, $this->html);
    }

    public static function hashOf(?string $json, ?string $html): string
    {
        if ($json === null && $html === null) {
            return self::NONE;
        }

        return sha1(($json === null ? "\0none" : 'j' . $json) . "\0\0" . ($html === null ? "\0none" : 'h' . $html));
    }

    public function jsonFile(): string
    {
        return $this->name . '.' . $this->kind . '.json';
    }

    public function htmlFile(): string
    {
        return $this->name . '.' . $this->kind . '.' . $this->ext;
    }

    /** The same part with other contents. */
    public function with(?string $json, ?string $html): self
    {
        return new self($this->kind, $this->name, $json, $html, $this->ext);
    }

    /** The same part, gone. */
    public function removed(): self
    {
        return new self($this->kind, $this->name, null, null, $this->ext);
    }

    public function isSection(): bool
    {
        return $this->kind === Part::SECTION;
    }
}
