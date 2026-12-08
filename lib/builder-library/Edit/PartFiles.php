<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Edit;

use BisonDigital\VariflowBuilder\Library\Parts\Loader;
use BisonDigital\VariflowBuilder\Library\Parts\Part;

/**
 * One site's parts folder (<templates>/<site>/_sections), for editing sections and components
 * from the control panel. Reading, and writing that can't leave a half-written file or overwrite
 * a change it didn't see:
 *
 *   - each file is written to a dotfile beside it (the loader skips dotfiles) and renamed over the
 *     old one, so a reader sees the old file or the new one, never part of either;
 *   - a write or delete names the hash of the files it was based on (PartSource::hash()); when the
 *     files on disk have a different hash it throws EditConflict and changes nothing;
 *   - writes and deletes in one folder take turns (an flock on a lock file in $lockDir, never in
 *     the parts folder, so nothing extra shows up beside the parts or in version control).
 *
 * Patterns aren't edited here: they have Builder › Patterns and their own files.
 */
final class PartFiles
{
    public const KINDS = [Part::SECTION, Part::COMPONENT];

    /** $ext: the partials' extension (PartialSyntax::$ext: "html" in EE, "twig" in Craft). */
    public function __construct(public readonly string $folder, private readonly ?string $lockDir = null, public readonly string $ext = 'html')
    {
    }

    public static function validKind(string $kind): bool
    {
        return in_array($kind, self::KINDS, true);
    }

    /** A name the loader reads: lowercase letters, digits, underscores; a letter first; up to 64. */
    public static function validName(string $name): bool
    {
        return preg_match('/^[a-z][a-z0-9_]{0,63}$/', $name) === 1;
    }

    public function exists(): bool
    {
        return is_dir($this->folder);
    }

    public function read(string $kind, string $name): PartSource
    {
        $empty = new PartSource($kind, $name, null, null, $this->ext);

        return $empty->with($this->file($empty->jsonFile()), $this->file($empty->htmlFile()));
    }

    /**
     * Why this part can't be written here, or null when it can: the folder must exist (or be
     * creatable) and be writable, and so must the part's files that exist.
     */
    public function unwritable(PartSource $part): ?string
    {
        if (! is_dir($this->folder)) {
            $parent = dirname($this->folder);

            return is_dir($parent) && is_writable($parent) ? null : sprintf('The parts folder %s doesn\'t exist, and its folder can\'t be written to.', $this->folder);
        }
        if (! is_writable($this->folder)) {
            return sprintf('The web server can\'t write to %s.', $this->folder);
        }
        foreach ([$part->jsonFile(), $part->htmlFile()] as $file) {
            $path = $this->folder . '/' . $file;
            if (is_file($path) && ! is_writable($path)) {
                return sprintf('The web server can\'t write to %s.', $path);
            }
        }

        return null;
    }

    /**
     * Writes $next's files (a null file is removed) when the files on disk still hash to
     * $expected. Returns what was there before.
     *
     * @throws EditConflict      the files changed since $expected
     * @throws \RuntimeException a file couldn't be written (nothing is left half-done)
     */
    public function write(PartSource $next, string $expected): PartSource
    {
        if (! is_dir($this->folder) && ! @mkdir($this->folder, 0775, true) && ! is_dir($this->folder)) {
            throw new \RuntimeException(sprintf('Couldn\'t create the parts folder %s.', $this->folder));
        }

        return $this->locked(function () use ($next, $expected): PartSource {
            $was = $this->read($next->kind, $next->name);
            if ($was->hash() !== $expected) {
                throw new EditConflict($was);
            }
            // The partial first, then the schema: the schema is what makes a part exist, so a new
            // part is never a schema without its partial. A failed schema write puts the old
            // partial back.
            $this->put($next->htmlFile(), $next->html);
            try {
                $this->put($next->jsonFile(), $next->json);
            } catch (\RuntimeException $e) {
                try {
                    $this->put($was->htmlFile(), $was->html);
                } catch (\RuntimeException) {
                    // Reported below with the original problem.
                }
                throw $e;
            }

            return $was;
        });
    }

    /**
     * Removes the part's files when they still hash to $expected. Returns what was there.
     *
     * @throws EditConflict
     */
    public function delete(string $kind, string $name, string $expected): PartSource
    {
        return $this->write(new PartSource($kind, $name, null, null, $this->ext), $expected);
    }

    /**
     * A copy of this folder at <$base>/<$site>/_sections with $next's files in place of the
     * current ones (removed when null), for checking a draft without touching the real files.
     * Returns the copy's templates base; remove it with discard().
     */
    public function draftCopy(PartSource $next, string $scratch, string $site): string
    {
        $base = rtrim($scratch, '/') . '/vfb-draft-' . bin2hex(random_bytes(6));
        $into = $base . '/' . $site . '/' . Loader::FOLDER;
        if (! @mkdir($into, 0775, true) && ! is_dir($into)) {
            throw new \RuntimeException(sprintf('Couldn\'t make a scratch folder to check the draft in (%s).', $base));
        }
        if (is_dir($this->folder)) {
            self::copyTree($this->folder, $into);
        }
        foreach ([$next->jsonFile() => $next->json, $next->htmlFile() => $next->html] as $file => $contents) {
            $contents === null ? @unlink($into . '/' . $file) : file_put_contents($into . '/' . $file, $contents);
        }

        return $base;
    }

    public static function discard(string $base): void
    {
        if ($base === '' || ! is_dir($base) || ! str_contains(basename($base), 'vfb-draft-')) {
            return;
        }
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $item) {
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($base);
    }

    private function file(string $name): ?string
    {
        $path = $this->folder . '/' . $name;
        if (! is_file($path)) {
            return null;
        }
        $contents = file_get_contents($path);

        return $contents === false ? null : $contents;
    }

    /** Writes (or, for null, removes) one file in place, atomically. */
    private function put(string $name, ?string $contents): void
    {
        $path = $this->folder . '/' . $name;
        if ($contents === null) {
            if (is_file($path) && ! @unlink($path)) {
                throw new \RuntimeException(sprintf('Couldn\'t remove %s.', $path));
            }

            return;
        }
        if (is_file($path) && file_get_contents($path) === $contents) {
            return;
        }
        $tmp = $this->folder . '/.' . $name . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($tmp, $contents, LOCK_EX) !== strlen($contents)) {
            @unlink($tmp);
            throw new \RuntimeException(sprintf('Couldn\'t write %s.', $path));
        }
        @chmod($tmp, is_file($path) ? (fileperms($path) & 0777) : (0666 & ~umask()));
        if (! @rename($tmp, $path)) {
            @unlink($tmp);
            throw new \RuntimeException(sprintf('Couldn\'t replace %s.', $path));
        }
    }

    /**
     * @template T
     * @param \Closure(): T $work
     * @return T
     */
    private function locked(\Closure $work): mixed
    {
        $dir = rtrim($this->lockDir ?? sys_get_temp_dir(), '/');
        $handle = @fopen($dir . '/vfb-edit-' . sha1($this->folder) . '.lock', 'c');
        if ($handle === false) {
            return $work();
        }
        try {
            flock($handle, LOCK_EX);

            return $work();
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    private static function copyTree(string $from, string $to): void
    {
        foreach (scandir($from) ?: [] as $name) {
            if ($name === '' || $name[0] === '.') {
                continue;
            }
            $src = $from . '/' . $name;
            if (is_dir($src)) {
                @mkdir($to . '/' . $name, 0775);
                self::copyTree($src, $to . '/' . $name);
            } elseif (is_file($src)) {
                copy($src, $to . '/' . $name);
            }
        }
    }
}
