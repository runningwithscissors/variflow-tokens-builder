<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Edit;

/** S2: what copying the starter kit would do (StarterKit::plan()). */
final class StarterPlan
{
    /**
     * @param array<string, string> $copy      source => target, to write (new files and conflicts)
     * @param list<string>          $same      targets already the same
     * @param list<string>          $conflicts targets there and different
     */
    public function __construct(
        public readonly array $copy,
        public readonly array $same,
        public readonly array $conflicts,
    ) {
    }
}
