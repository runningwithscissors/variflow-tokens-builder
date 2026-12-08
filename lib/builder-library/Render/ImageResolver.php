<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Render;

/** An image field's value (a file ID, or a path) as what a partial needs. */
interface ImageResolver
{
    /** @return array{url: string, alt: string, title: string, width: string, height: string}|null null when the file is gone */
    public function resolve(int|string $value): ?array;
}
