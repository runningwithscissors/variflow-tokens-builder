<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Parts;

/**
 * B9: where a thumbnail reference's file is: EE's file records in EE (Service\EeThumbnails, the
 * image field's own lookup), Craft's assets in Builder for Craft, a map in tests and the browser
 * fixture. Thumbnails asks; this only finds.
 */
interface ThumbnailFiles
{
    /**
     * The file a reference names ("12", "{file:12:url}", "{filedir_3}hero.webp", "asset:logo", a
     * URL or a site path): its URL, its size in pixels (0 when unknown) and whether it's an image;
     * null when there's no such file.
     *
     * @return array{url: string, w: int, h: int, image: bool}|null
     */
    public function find(string $reference): ?array;
}
