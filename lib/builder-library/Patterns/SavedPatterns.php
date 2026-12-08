<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Patterns;

use BisonDigital\VariflowBuilder\Library\Parts\Issue;
use BisonDigital\VariflowBuilder\Library\Parts\Part;
use BisonDigital\VariflowBuilder\Library\Parts\Pattern;
use BisonDigital\VariflowBuilder\Library\Parts\Schema;

/**
 * Saved patterns read as the loader reads pattern files: the row's file form (SavedPattern::fileJson())
 * through the same strict Schema, then a Pattern with source "db" and file "saved:<name>" (what
 * issues, verify and Builder › Parts show for it).
 */
final class SavedPatterns
{
    public const PREFIX = 'saved:';

    /** "saved:newsletter" */
    public static function file(string $name): string
    {
        return self::PREFIX . $name;
    }

    public static function isSaved(?string $file): bool
    {
        return $file !== null && str_starts_with($file, self::PREFIX);
    }

    /** @return array{0: Pattern|null, 1: list<Issue>} */
    public static function read(SavedPattern $saved): array
    {
        $rel = 'patterns/' . $saved->name . '.pattern.json';
        $file = self::file($saved->name);
        [$part, $issues] = Schema::read($saved->fileJson(), $rel, Part::PATTERN);
        $issues = array_map(fn (Issue $i) => new Issue($i->severity, $i->code, $i->message, $i->file === $rel ? $file : $i->file, null, $i->pointer), $issues);
        if (! $part instanceof Pattern) {
            return [null, $issues];
        }

        return [self::wrap($part, $saved), $issues];
    }

    /** A pattern read from a saved row's file form, as the saved pattern it is. */
    public static function wrap(Pattern $p, SavedPattern $saved): Pattern
    {
        $out = new Pattern(
            $p->name,
            $p->label,
            $p->description,
            $p->icon,
            $p->version,
            self::file($saved->name),
            $p->lines,
            $p->lock,
            $p->root,
            $p->editable,
            $p->tree,
            null,
            Pattern::SOURCE_DB,
            ['id' => (int) $saved->id, 'createdBy' => $saved->createdBy, 'createdAt' => $saved->createdAt, 'updatedBy' => $saved->updatedBy, 'updatedAt' => $saved->updatedAt],
        );
        // B9: its Library thumbnail (the row's, read through the schema).
        $out->thumbnail = $p->thumbnail;

        return $out;
    }

    /** The loader's warning when a file pattern and a saved one share a name: the file wins. */
    public static function shadowed(string $name, string $patternFile): Issue
    {
        return Issue::warning('saved_shadowed', sprintf(
            '%s and the pattern saved in the editor as "%s" share a name: the file wins, so the saved one isn\'t used. If the file is its export, delete the saved one (Builder › Patterns, or export-pattern --delete-db); otherwise rename it.',
            $patternFile,
            $name,
        ), self::file($name));
    }
}
