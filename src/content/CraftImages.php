<?php

namespace BisonDigital\VariflowBuilder\Craft\content;

use BisonDigital\VariflowBuilder\Craft\services\Gate;
use BisonDigital\VariflowBuilder\Library\Render\ImageResolver;
use Craft;
use craft\elements\Asset;

/**
 * An image field's value as a file: an asset ID (what the editor stores), "asset:logo" (a Variflow
 * asset, from the live build, so a replaced file follows), or a URL or site path as it is. Alt
 * text is the asset's alt, else its title unless that's just the file name. Read once per request.
 */
final class CraftImages implements ImageResolver
{
    public const ASSET_PREFIX = 'asset:';

    /** @var array<string, array{url: string, alt: string, title: string, width: string, height: string}|null> */
    private static array $cache = [];

    public function __construct(private readonly int $siteId)
    {
    }

    public function resolve(int|string $value): ?array
    {
        $key = $this->siteId . '|' . $value;
        if (array_key_exists($key, self::$cache)) {
            return self::$cache[$key];
        }
        $v = trim((string) $value);
        if (str_starts_with($v, self::ASSET_PREFIX)) {
            $asset = null;
            try {
                $asset = Gate::service()?->namedAsset($this->siteId, $v);
            } catch (\Throwable) {
            }

            return self::$cache[$key] = $asset === null ? null : ['url' => (string) $asset['url'], 'alt' => (string) ($asset['alt'] ?? ''), 'title' => (string) ($asset['label'] ?? ''), 'width' => '', 'height' => ''];
        }
        if (preg_match('#^(https?:)?/#', $v) === 1) {
            return self::$cache[$key] = ['url' => $v, 'alt' => '', 'title' => '', 'width' => '', 'height' => ''];
        }
        if (! ctype_digit($v)) {
            return self::$cache[$key] = null;
        }
        $file = Asset::find()->id((int) $v)->siteId($this->siteId)->status(null)->one();
        $url = $file?->getUrl();
        if ($file === null || $url === null) {
            return self::$cache[$key] = null;
        }
        $title = (string) $file->title;
        $named = pathinfo((string) $file->filename, PATHINFO_FILENAME);

        return self::$cache[$key] = [
            'url' => (string) $url,
            // The title only when someone wrote one: Craft makes it from the file name on upload.
            'alt' => trim((string) ($file->alt ?: (strcasecmp($title, $named) !== 0 && strcasecmp($title, \craft\helpers\Assets::filename2Title($named)) !== 0 ? $title : ''))),
            'title' => $title,
            'width' => $file->getWidth() ? (string) $file->getWidth() : '',
            'height' => $file->getHeight() ? (string) $file->getHeight() : '',
        ];
    }
}
