<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Parts;

/**
 * B9: a part's or pattern's Library thumbnail (the schema's "thumbnail"). Thumbnails are images
 * people make and upload like any other (EE's File Manager), so a part stores only a reference, in
 * one of the image field's forms:
 *
 *   12 or "12"              a file ID
 *   "{file:12:url}"         EE's file tag
 *   "{filedir_3}hero.webp"  an upload directory and file name
 *   "asset:hero"            a Variflow asset (Tokens › Assets)
 *   "https://…" or "/…"     a URL or a site path, as it is
 *
 * EE serves the file from its own URL: Builder has no endpoint and no thumbnails folder. A
 * reference that points nowhere (a database that didn't travel with the part files) or at a file
 * that isn't an image never blocks anything: the Library draws its fallback (a pattern's or a
 * shell's schematic, a component's icon) and verify warns (thumbnail_missing, thumbnail_not_image).
 *
 * CMS-neutral: the files are a ThumbnailFiles (EE: Service\EeThumbnails).
 */
final class Thumbnails
{
    public const MISSING = 'thumbnail_missing';
    public const NOT_IMAGE = 'thumbnail_not_image';

    /** The forms a reference may take (for the schema's message). */
    public const FORMS = 'a file ID (12), "{file:12:url}", "{filedir_3}name.webp", "asset:<name>", a URL or a site path';

    /** @var array<string, array{url: string, w: int, h: int, image: bool}|null> */
    private array $cache = [];

    public function __construct(private readonly ?ThumbnailFiles $files)
    {
    }

    /** Is this a thumbnail reference in one of the accepted forms? */
    public static function valid(mixed $v): bool
    {
        if (is_int($v)) {
            return $v > 0;
        }
        if (! is_string($v) || $v !== trim($v) || $v === '' || strlen($v) > 500) {
            return false;
        }

        return preg_match('/^[1-9]\d*$/', $v) === 1
            || preg_match('/^\{file:\d+:url\}$/', $v) === 1
            || preg_match('/^\{filedir_\d+\}[^\s{}]+$/', $v) === 1
            || preg_match('/^asset:[a-z0-9][a-z0-9_-]*$/i', $v) === 1
            || preg_match('#^(https?:)?//[^\s"<>]+$#i', $v) === 1
            || preg_match('#^/[^\s"<>]*$#', $v) === 1;
    }

    /** A reference as stored: a file ID as its digits. */
    public static function normalise(int|string $v): string
    {
        return is_int($v) ? (string) $v : trim($v);
    }

    /** The file a reference names, or null (not found, or no files to ask). @return array{url: string, w: int, h: int, image: bool}|null */
    public function file(string $reference): ?array
    {
        if ($this->files === null) {
            return null;
        }
        if (! array_key_exists($reference, $this->cache)) {
            try {
                $this->cache[$reference] = $this->files->find($reference);
            } catch (\Throwable) {
                $this->cache[$reference] = null;
            }
        }

        return $this->cache[$reference];
    }

    /**
     * What the editor's data carries for a part's thumbnail: {url, w, h}, or null (none, missing,
     * not an image: the Library draws the fallback). URLs only, never the image.
     *
     * @return array{url: string, w: int, h: int}|null
     */
    public function of(?string $reference): ?array
    {
        if ($reference === null || $reference === '') {
            return null;
        }
        $file = $this->file($reference);
        if ($file === null || ! $file['image'] || $file['url'] === '') {
            return null;
        }

        return ['url' => $file['url'], 'w' => max(0, (int) $file['w']), 'h' => max(0, (int) $file['h'])];
    }

    /**
     * Verify's warnings for the parts' and patterns' thumbnails: thumbnail_missing (the file isn't
     * found, so the fallback shows) and thumbnail_not_image.
     *
     * @return list<Issue>
     */
    public function issues(PartSet $set): array
    {
        if ($this->files === null) {
            return [];
        }
        $out = [];
        foreach ($set->parts as $part) {
            $ref = $part->thumbnail;
            if ($ref === null) {
                continue;
            }
            $fallback = $part instanceof Component ? 'its icon' : 'its schematic';
            $file = $this->file($ref);
            if ($file === null) {
                $out[] = Issue::warning(self::MISSING, sprintf(
                    'The thumbnail "%s" isn\'t on this site, so the Library shows %s instead. Its file may be in a database that didn\'t travel with the part files: upload the image again and set it in Builder › Parts › Edit (or Builder › Patterns), or fix the reference.',
                    $ref,
                    $fallback,
                ), $part->file, $part->line('/thumbnail'), '/thumbnail');
            } elseif (! $file['image']) {
                $out[] = Issue::warning(self::NOT_IMAGE, sprintf(
                    'The thumbnail "%s" isn\'t an image, so the Library shows %s instead. Choose an image file (JPEG, PNG, WebP, GIF, AVIF or SVG).',
                    $ref,
                    $fallback,
                ), $part->file, $part->line('/thumbnail'), '/thumbnail');
            }
        }

        return $out;
    }

    /** Does a URL's file name look like an image? (For references without a file record: assets, URLs.) */
    public static function looksLikeImage(string $url): bool
    {
        $path = (string) parse_url($url, PHP_URL_PATH);
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        return $ext === '' || in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'svg'], true);
    }
}
