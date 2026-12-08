<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Edit;

/**
 * S2: Builder's starter kit (the add-on's starter/ folder): parts and a design file for a site's
 * parts folder, and a stylesheet. plan() says what copying would do; apply() does it. A file that's
 * there and the same is skipped; one that differs is a conflict, overwritten only with $force.
 * Pure filesystem, no EE: the EE command (Commands\CommandStarter) and, later, Craft's use it.
 */
final class StarterKit
{
    public const PARTS = '_sections';
    public const CSS = 'builder-starter.css';

    public function __construct(private readonly string $root)
    {
    }

    /** @return array<string, string> source file => target file */
    public function files(string $partsFolder, string $cssFile): array
    {
        $out = [];
        $parts = $this->root . '/' . self::PARTS;
        if (! is_dir($parts)) {
            throw new \RuntimeException(sprintf('The starter kit is missing (%s).', $parts));
        }
        $list = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($parts, \FilesystemIterator::SKIP_DOTS)) as $f) {
            // Hidden files (.DS_Store, a dev copy's marker) aren't part of the kit.
            if (! str_starts_with($f->getFilename(), '.')) {
                $list[] = substr($f->getPathname(), strlen($parts) + 1);
            }
        }
        sort($list);
        foreach ($list as $rel) {
            $out[$parts . '/' . $rel] = rtrim($partsFolder, '/') . '/' . $rel;
        }
        $out[$this->root . '/' . self::CSS] = $cssFile;

        return $out;
    }

    public function plan(string $partsFolder, string $cssFile): StarterPlan
    {
        $copy = [];
        $same = [];
        $conflicts = [];
        foreach ($this->files($partsFolder, $cssFile) as $from => $to) {
            if (! is_file($to)) {
                $copy[$from] = $to;
            } elseif (file_get_contents($to) === file_get_contents($from)) {
                $same[] = $to;
            } else {
                $conflicts[] = $to;
                $copy[$from] = $to;
            }
        }

        return new StarterPlan($copy, $same, $conflicts);
    }

    /** @return list<string> the files written */
    public function apply(StarterPlan $plan, bool $force = false): array
    {
        if ($plan->conflicts !== [] && ! $force) {
            throw new \RuntimeException('Files are in the way: ' . implode(', ', $plan->conflicts));
        }
        $written = [];
        foreach ($plan->copy as $from => $to) {
            $dir = dirname($to);
            if (! is_dir($dir) && ! @mkdir($dir, 0775, true) && ! is_dir($dir)) {
                throw new \RuntimeException(sprintf('Couldn\'t make the folder %s.', $dir));
            }
            if (@copy($from, $to) === false) {
                throw new \RuntimeException(sprintf('Couldn\'t write %s.', $to));
            }
            $written[] = $to;
        }

        return $written;
    }
}
