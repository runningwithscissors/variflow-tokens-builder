<?php

namespace BisonDigital\VariflowBuilder\Craft\variables;

use BisonDigital\VariflowBuilder\Craft\services\Gate;
use BisonDigital\VariflowBuilder\Library\Design\DesignCss;
use BisonDigital\VariflowBuilder\Library\Grid\LayoutStyle;
use BisonDigital\VariflowBuilder\Library\Motion\MotionScript;
use BisonDigital\VariflowBuilder\Library\Tokens\DesignTokens;
use Craft;
use Twig\Markup;

/**
 * craft.variflowBuilder (S3): the ExpressionEngine add-on's four stylesheet tags, for the current
 * site. Templates normally use the functions (twig\Extension): variflowBuilderCss() and so on.
 *
 *   craft.variflowBuilder.css()        design + layout + motion without Tokens; with Tokens, the layout only
 *   craft.variflowBuilder.layoutCss()  the grid's layout classes (with or without Tokens)
 *   craft.variflowBuilder.designCss()  design.json's values and schemes as CSS variables (without Tokens)
 *   craft.variflowBuilder.motionCss()  design.json's motion presets and their script (without Tokens)
 *
 * With Tokens, use variflowCss() and variflowMotionCss() for the token CSS and motion.
 * Nothing here ever throws into a template: a problem logs and outputs nothing.
 */
class BuilderVariable
{
    public function css(): Markup
    {
        $tokens = Gate::tokens(self::site());
        if (! $tokens instanceof DesignTokens) {
            return $this->layoutCss();
        }

        return new Markup($this->designCss() . $this->layoutCss() . $this->motionCss(), 'UTF-8');
    }

    public function layoutCss(): Markup
    {
        try {
            $tokens = Gate::tokens(self::site());
            if ($tokens === null) {
                Craft::warning('Variflow Builder: no layout stylesheet: ' . (string) Gate::problem(self::site()), 'variflow-builder');

                return new Markup('', 'UTF-8');
            }

            return new Markup(LayoutStyle::html($tokens), 'UTF-8');
        } catch (\Throwable $e) {
            Craft::error('Variflow Builder: layoutCss() failed: ' . $e->getMessage(), 'variflow-builder');

            return new Markup('', 'UTF-8');
        }
    }

    public function designCss(): Markup
    {
        $tokens = Gate::tokens(self::site());
        if (! $tokens instanceof DesignTokens) {
            return new Markup('', 'UTF-8');
        }
        $css = DesignCss::css($tokens->design);

        return new Markup($css === '' ? '' : '<style id="variflow-builder-design">' . str_ireplace('</style', '<\/style', $css) . '</style>', 'UTF-8');
    }

    public function motionCss(): Markup
    {
        $tokens = Gate::tokens(self::site());
        $css = $tokens instanceof DesignTokens ? $tokens->motionCss() : null;
        if ($css === null) {
            return new Markup('', 'UTF-8');
        }

        return new Markup('<style id="variflow-builder-motion">' . str_ireplace('</style', '<\/style', $css) . '</style>'
            . '<script id="variflow-builder-motion-script">' . str_ireplace('</script', '<\/script', MotionScript::source()) . '</script>', 'UTF-8');
    }

    private static function site(): int
    {
        return (int) Craft::$app->getSites()->getCurrentSite()->id;
    }
}
