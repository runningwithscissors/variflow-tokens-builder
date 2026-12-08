<?php

namespace BisonDigital\VariflowBuilder\Craft\web;

use Craft;

/**
 * The page editor's components bundle (components/vite.builder.config.js, copied to lib/editor by
 * tools/build.php): published to Craft's CP resources, its entry module found through Vite's
 * manifest. Its chunks import each other by relative URL, so the folder is published whole.
 */
final class EditorAsset
{
    public static function dir(): string
    {
        return dirname(__DIR__, 2) . '/lib/editor';
    }

    /** The entry module's URL, or null when the bundle isn't there. */
    public static function entry(): ?string
    {
        return self::entryIn(self::dir());
    }

    /** S3: Builder's own <vf-picker> (lib/picker, components/vite.builder-picker.config.js), for a site without Tokens. */
    public static function picker(): ?string
    {
        return self::entryIn(dirname(__DIR__, 2) . '/lib/picker');
    }

    private static function entryIn(string $dir): ?string
    {
        $manifest = is_file($dir . '/manifest.json') ? json_decode((string) file_get_contents($dir . '/manifest.json'), true) : null;
        foreach (is_array($manifest) ? $manifest : [] as $chunk) {
            if (is_array($chunk) && ! empty($chunk['isEntry']) && isset($chunk['file']) && is_file($dir . '/' . $chunk['file'])) {
                return self::published($dir, $chunk['file']);
            }
        }

        return null;
    }

    /** A file in the bundle (vfb-bridge.js for the live canvas), or null. */
    public static function url(string $file): ?string
    {
        return self::published(self::dir(), $file);
    }

    private static function published(string $dir, string $file): ?string
    {
        if (! is_file($dir . '/' . $file)) {
            return null;
        }
        $base = Craft::$app->getAssetManager()->getPublishedUrl($dir, true);

        return $base === false || $base === null ? null : rtrim((string) $base, '/') . '/' . $file;
    }
}
