<?php

namespace BisonDigital\VariflowBuilder\Craft\render;

use BisonDigital\VariflowBuilder\Library\Render\PartialEngine;
use Craft;
use craft\web\View;
use Twig\Error\Error as TwigError;
use Twig\Source;

/**
 * Partials as Twig templates in the site's template mode, so the site's own functions, filters
 * and globals work in them. Builder's variables arrive flat and escaped, as EE's parser takes them
 * ("vfb:field:heading", "vfb:entries" => rows); here they become nested values:
 *
 *   {vfb:field:heading}        {{ vfb.field.heading }}
 *   {vfb:field:image:alt}      {{ vfb.field.image.alt }}
 *   {vfb:attrs}                {{ vfb.attrs }}
 *   {vfb:entries}…{/vfb:entries}  {% for entry in vfb.entries %}{{ entry.title }}{% endfor %}
 *
 * Builder escapes its values before a partial gets them (as in EE), so partials render with Twig's
 * autoescaping off: a value prints as given, and compares as a string ({% if vfb.field.spots == 0 %}).
 * Anything else a partial prints (the site's own variables) should be escaped with |e. A value
 * with children (image and image.alt, link.url) is a VfbValue, empty when its own text is.
 */
final class TwigEngine implements PartialEngine
{
    public function render(string $source, array $vars): string
    {
        return self::inSiteMode(static fn (View $view): string => $view->renderString(self::wrap($source), self::context($vars), View::TEMPLATE_MODE_SITE));
    }

    public function problem(string $source): ?string
    {
        return self::inSiteMode(static function (View $view) use ($source): ?string {
            $twig = $view->getTwig();
            try {
                $twig->parse($twig->tokenize(new Source(self::wrap($source), 'partial')));
            } catch (TwigError $e) {
                return sprintf('%s (line %d).', rtrim($e->getRawMessage(), '.'), $e->getTemplateLine());
            }

            return null;
        });
    }

    /**
     * Builder's flat variables as Twig's context: "a:b:c" keys nested, each node a VfbValue,
     * lists of rows (the entries pair) as lists of contexts.
     *
     * @param array<string, mixed> $vars
     * @return array<string, mixed>
     */
    public static function context(array $vars): array
    {
        $tree = [];
        foreach ($vars as $key => $value) {
            $parts = explode(':', (string) $key);
            $last = array_pop($parts);
            $node = &$tree;
            foreach ($parts as $part) {
                $node[$part] ??= ['#' => null, 'kids' => []];
                $node = &$node[$part]['kids'];
            }
            $node[$last] ??= ['#' => null, 'kids' => []];
            $node[$last]['#'] = $value;
            unset($node);
        }

        return array_map(self::value(...), $tree);
    }

    /** Autoescaping off, on the partial's first line so error lines still match. */
    private static function wrap(string $source): string
    {
        return '{% autoescape false %}' . $source . '{% endautoescape %}';
    }

    /** @param array{'#': mixed, kids: array<string, mixed>} $node */
    private static function value(array $node): mixed
    {
        $value = $node['#'];
        if (is_array($value)) {
            // A pair's rows: each row its own little context.
            return array_map(static fn ($row) => is_array($row) ? self::context($row) : $row, array_values($value));
        }

        $text = is_scalar($value) || $value instanceof \Stringable ? (string) $value : '';

        return $node['kids'] === [] ? $text : new VfbValue($text, array_map(self::value(...), $node['kids']));
    }

    /** Run $fn with the view in site mode (the site's Twig), then put the mode back. */
    private static function inSiteMode(\Closure $fn): mixed
    {
        $view = Craft::$app->getView();
        $mode = $view->getTemplateMode();
        try {
            if ($mode !== View::TEMPLATE_MODE_SITE) {
                $view->setTemplateMode(View::TEMPLATE_MODE_SITE);
            }

            return $fn($view);
        } finally {
            if ($view->getTemplateMode() !== $mode) {
                $view->setTemplateMode($mode);
            }
        }
    }
}
