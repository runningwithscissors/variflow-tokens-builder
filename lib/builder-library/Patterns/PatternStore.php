<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Patterns;

/**
 * Where saved patterns live (B5): the variflow_builder_patterns table in EE (Service\DbPatternStore),
 * memory or a JSON file in tests and the browser fixture (MemoryPatternStore).
 */
interface PatternStore
{
    /** A site's saved patterns, by name. @return list<SavedPattern> */
    public function all(int $siteId): array;

    public function get(int $id): ?SavedPattern;

    public function byName(int $siteId, string $name): ?SavedPattern;

    /** Insert (no id) or update; returns the row as stored, with its id. */
    public function save(SavedPattern $pattern): SavedPattern;

    public function delete(int $id): void;
}
