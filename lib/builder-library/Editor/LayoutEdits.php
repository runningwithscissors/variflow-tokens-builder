<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Editor;

/**
 * Changing a layout's preset keeps what its columns hold. With fewer columns, the extra
 * columns' items move to the end of the last column that's kept; with more, the new columns are
 * empty. The editor does the same (components/src/builder/state.js) and asks for a confirm when
 * the column count changes.
 */
final class LayoutEdits
{
    /**
     * @param array<string, mixed> $layout {"id", "preset", "columns", "order"?}
     * @return array<string, mixed>
     */
    public static function changePreset(array $layout, string $preset, int $columns): array
    {
        $columns = max(1, $columns);
        $old = array_values(array_map(fn ($c) => is_array($c) ? array_values($c) : [], (array) ($layout['columns'] ?? [])));
        $new = array_slice($old, 0, $columns);
        for ($i = $columns; $i < count($old); $i++) {
            array_push($new[$columns - 1], ...$old[$i]);
        }
        while (count($new) < $columns) {
            $new[] = [];
        }
        $layout['preset'] = $preset;
        // A preset has its own spans: custom ones (B4) go.
        unset($layout['spans']);
        $layout['columns'] = $new;

        return $layout;
    }
}
