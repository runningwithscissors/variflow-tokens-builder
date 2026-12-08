<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Grid;

use BisonDigital\VariflowBuilder\Library\Tokens\TokenSource;
use BisonDigital\VariflowBuilder\Library\Tokens\Where;

/**
 * S1: what {exp:variflow_builder:layout_css} outputs: the layout stylesheet as a <style>, in both
 * modes. With Variflow Tokens, compiled from the live build's grid (the same CSS as Tokens' own
 * layout stylesheet; Tokens' CSS declares the grid's variables). Without it, from the design file,
 * with the variables declared too, in the same cascade layer so a site's own CSS still wins.
 */
final class LayoutStyle
{
    /** The CSS, or null when there's no grid (Tokens' token file has none). */
    public static function css(?TokenSource $tokens): ?string
    {
        $array = $tokens?->grid();
        if ($array === null) {
            return null;
        }
        $grid = Grid::fromArray($array);
        $css = (new LayoutCompiler())->compile($grid, Grid::PREFIX, true);
        if (! Where::design($tokens)) {
            return $css;
        }
        $vars = implode(';', array_map(fn (string $k, string $v) => $k . ':' . $v, array_keys($grid->variables()), $grid->variables()));

        return '@layer ' . LayoutCompiler::LAYER . '{:root{' . $vars . '}}' . $css;
    }

    /** The <style> element, or '' when there's no grid. */
    public static function html(?TokenSource $tokens): string
    {
        $css = self::css($tokens);

        return $css === null ? '' : '<style id="variflow-builder-layout">' . str_ireplace('</style', '<\/style', $css) . '</style>';
    }
}
