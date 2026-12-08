<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Edit;

/**
 * A save or delete refused because the part's files changed since the editor opened them (a
 * deploy, a code editor, another member). $current is what's on disk now.
 */
final class EditConflict extends \RuntimeException
{
    public function __construct(public readonly PartSource $current)
    {
        parent::__construct(sprintf('%s changed on disk after it was opened, so it wasn\'t overwritten.', $current->name));
    }
}
