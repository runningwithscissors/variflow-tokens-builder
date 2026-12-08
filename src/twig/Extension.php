<?php

namespace BisonDigital\VariflowBuilder\Craft\twig;

use BisonDigital\VariflowBuilder\Craft\variables\BuilderVariable;
use Twig\Extension\AbstractExtension;
use Twig\Markup;
use Twig\TwigFunction;

/**
 * Builder's stylesheet functions for templates (S3), named like Variflow Tokens' variflowCss():
 *
 *   {{ variflowBuilderCss() }}        design + layout + motion without Tokens; with Tokens, the layout only
 *   {{ variflowBuilderLayoutCss() }}  the grid's layout classes (with or without Tokens)
 *   {{ variflowBuilderDesignCss() }}  design.json's values and schemes as CSS variables (without Tokens)
 *   {{ variflowBuilderMotionCss() }}  design.json's motion presets and their script (without Tokens)
 *
 * The same four are craft.variflowBuilder.css() and so on (BuilderVariable).
 */
final class Extension extends AbstractExtension
{
    public function getFunctions(): array
    {
        $out = new BuilderVariable();

        return [
            new TwigFunction('variflowBuilderCss', static fn (): Markup => $out->css()),
            new TwigFunction('variflowBuilderLayoutCss', static fn (): Markup => $out->layoutCss()),
            new TwigFunction('variflowBuilderDesignCss', static fn (): Markup => $out->designCss()),
            new TwigFunction('variflowBuilderMotionCss', static fn (): Markup => $out->motionCss()),
        ];
    }
}
