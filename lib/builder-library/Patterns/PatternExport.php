<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Patterns;

use BisonDigital\VariflowBuilder\Library\Parts\ContentLookup;
use BisonDigital\VariflowBuilder\Library\Parts\Issue;
use BisonDigital\VariflowBuilder\Library\Parts\Part;
use BisonDigital\VariflowBuilder\Library\Parts\PartSet;
use BisonDigital\VariflowBuilder\Library\Parts\Pattern;
use BisonDigital\VariflowBuilder\Library\Parts\Schema;
use BisonDigital\VariflowBuilder\Library\Parts\TreeValidator;
use BisonDigital\VariflowBuilder\Library\Tokens\TokenSource;

/**
 * variflow:builder:export-pattern's work (B5), without EE: a saved pattern written as a pattern file
 * (`<name>.pattern.json`, the file format, version, lock, editable and tree included), then the
 * written file read back and checked as verify checks a pattern file (Schema, both TreeValidator
 * passes, no HTML). Exit codes as verify's: 0 clean, 1 problems, 2 can't run.
 */
final class PatternExport
{
    public const OK = 0;
    public const PROBLEMS = 1;
    public const CANT_RUN = 2;

    public static function path(string $dir, string $name): string
    {
        return rtrim($dir, '/') . '/' . $name . '.pattern.json';
    }

    /**
     * Write the file. Refuses to overwrite one that's there without $force.
     *
     * @throws \RuntimeException when it can't (the file exists, the folder can't be made or written)
     */
    public static function write(SavedPattern $pattern, string $dir, bool $force = false): string
    {
        $file = self::path($dir, $pattern->name);
        if (is_file($file) && ! $force) {
            throw new \RuntimeException(sprintf('%s exists: pass --force to overwrite it.', $file));
        }
        if (! is_dir($dir) && ! @mkdir($dir, 0775, true) && ! is_dir($dir)) {
            throw new \RuntimeException(sprintf('Can\'t make the folder %s.', $dir));
        }
        if (@file_put_contents($file, $pattern->fileJson()) === false) {
            throw new \RuntimeException(sprintf('Can\'t write %s.', $file));
        }

        return $file;
    }

    /**
     * The written file checked as a pattern file of the site (its sections and components, the
     * live build). Issues name the file as verify would (patterns/<name>.pattern.json).
     *
     * @return list<Issue>
     */
    public static function verify(string $file, PartSet $site, int $maxDepth = 3, ?TokenSource $tokens = null, ?ContentLookup $content = null): array
    {
        $rel = 'patterns/' . basename($file);
        [$pattern, $issues] = Schema::read((string) file_get_contents($file), $rel, Part::PATTERN);
        if (! $pattern instanceof Pattern) {
            return $issues;
        }
        array_push($issues, ...(new TreeValidator($site, $maxDepth))->pattern($pattern));
        if ($tokens !== null && ! PatternSaver::hasErrors($issues)) {
            array_push($issues, ...(new TreeValidator($site, $maxDepth, $tokens, $content))->pattern($pattern));
        }
        array_push($issues, ...(new PatternSaver($site, $maxDepth))->html($pattern));

        return $issues;
    }
}
