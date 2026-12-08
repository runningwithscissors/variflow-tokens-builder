<?php

namespace BisonDigital\VariflowBuilder\Craft\editor;

use BisonDigital\VariflowBuilder\Craft\content\CraftImages;
use BisonDigital\VariflowBuilder\Library\Parts\ThumbnailFiles;
use BisonDigital\VariflowBuilder\Library\Parts\Thumbnails;
use craft\elements\Asset;

/**
 * Library thumbnails' files on Craft: an asset ID, a Variflow asset ("asset:logo"), or a URL or
 * site path as it is.
 */
final class CraftThumbnails implements ThumbnailFiles
{
    public function __construct(private readonly int $siteId)
    {
    }

    public function find(string $reference): ?array
    {
        $found = (new CraftImages($this->siteId))->resolve($reference);
        if ($found === null) {
            return null;
        }
        if (ctype_digit(trim($reference))) {
            $asset = Asset::find()->id((int) $reference)->siteId($this->siteId)->status(null)->one();

            return ['url' => $found['url'], 'w' => (int) $found['width'], 'h' => (int) $found['height'], 'image' => $asset?->kind === Asset::KIND_IMAGE];
        }

        return ['url' => $found['url'], 'w' => 0, 'h' => 0, 'image' => Thumbnails::looksLikeImage($found['url'])];
    }
}
