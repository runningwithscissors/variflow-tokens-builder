<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Patterns;

/**
 * Saved patterns in memory, or in a JSON file when given one (the browser fixture keeps a store per
 * test page there, so saves outlive its one-request PHP runs). For tests; EE uses DbPatternStore.
 */
final class MemoryPatternStore implements PatternStore
{
    /** @var array<int, SavedPattern> */
    private array $rows = [];
    private int $next = 1;

    public function __construct(private readonly ?string $file = null)
    {
        if ($file !== null && is_file($file)) {
            $data = json_decode((string) file_get_contents($file), true);
            foreach ((array) ($data['rows'] ?? []) as $row) {
                $p = SavedPattern::fromRow((array) $row);
                $this->rows[(int) $p->id] = $p;
            }
            $this->next = max(1, (int) ($data['next'] ?? 1));
        }
    }

    public function all(int $siteId): array
    {
        $out = array_values(array_filter($this->rows, fn (SavedPattern $p) => $p->siteId === $siteId));
        usort($out, fn (SavedPattern $a, SavedPattern $b) => strcmp($a->name, $b->name));

        return $out;
    }

    public function get(int $id): ?SavedPattern
    {
        return $this->rows[$id] ?? null;
    }

    public function byName(int $siteId, string $name): ?SavedPattern
    {
        foreach ($this->rows as $p) {
            if ($p->siteId === $siteId && $p->name === $name) {
                return $p;
            }
        }

        return null;
    }

    public function save(SavedPattern $pattern): SavedPattern
    {
        if ($pattern->id === null) {
            $pattern = $pattern->with(['id' => $this->next++]);
        }
        $this->rows[(int) $pattern->id] = $pattern;
        $this->flush();

        return $pattern;
    }

    public function delete(int $id): void
    {
        unset($this->rows[$id]);
        $this->flush();
    }

    private function flush(): void
    {
        if ($this->file === null) {
            return;
        }
        @mkdir(dirname($this->file), 0775, true);
        $rows = array_map(fn (SavedPattern $p) => ['id' => $p->id] + $p->toRow(), array_values($this->rows));
        file_put_contents($this->file, json_encode(['next' => $this->next, 'rows' => $rows], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }
}
