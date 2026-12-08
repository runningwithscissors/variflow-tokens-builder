<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Parts;

/**
 * Space above and Space below: two appearance controls Builder gives every component, so editors
 * can open up or tighten the gap around one item without each part declaring them.
 *
 *   - offered from one token group, the site's spacing scale (config.php's
 *     variflow_builder_spacing, "space" by default; "n" turns them off);
 *   - stored like any appearance value (node.appearance.space_above = "space.8"), so validation,
 *     locks, the licence, Tokens' usage, renames and remaps cover them;
 *   - empty is "Standard": nothing is output, and the site's own spacing applies;
 *   - rendered as margin-block-start / margin-block-end on the component's outer element (an
 *     inline style, so it wins over the stylesheet's gap between items, with nothing to add to it).
 *
 * A component with its own control named space_above or space_below keeps it; "spacing": false
 * in a component's schema leaves both out.
 */
final class Spacing
{
    public const ABOVE = 'space_above';
    public const BELOW = 'space_below';

    /** The default group: Variflow's spacing scale. */
    public const GROUP = 'space';

    /** control name => the CSS property it sets */
    public const PROPERTIES = [self::ABOVE => 'margin-block-start', self::BELOW => 'margin-block-end'];

    /** @return array<string, Control> */
    public static function controls(string $group): array
    {
        return [
            self::ABOVE => new Control(self::ABOVE, Control::TOKEN, 'Space above', '', '', $group, 'dimension', builtin: true),
            self::BELOW => new Control(self::BELOW, Control::TOKEN, 'Space below', '', '', $group, 'dimension', builtin: true),
        ];
    }

    /**
     * The group from config.php's value: null (unset) is the default group, "n" (or "") is off.
     */
    public static function group(mixed $config): ?string
    {
        if ($config === null || $config === false) {
            return self::GROUP;
        }
        $value = trim((string) $config);

        return $value === '' || $value === 'n' ? null : $value;
    }

    /**
     * An inline style for a component's outer element, added to the first tag of its rendered
     * partial (merged into a style attribute it already has). Markup that doesn't start with an
     * element is returned as it is.
     */
    public static function apply(string $html, string $css): string
    {
        if ($css === '') {
            return $html;
        }
        if (preg_match('/^\s*\K<([a-zA-Z][a-zA-Z0-9-]*)\b([^>]*)>/', $html, $m, PREG_OFFSET_CAPTURE) !== 1) {
            return $html;
        }
        [$whole, $start] = $m[0];
        $attrs = $m[2][0];
        if (preg_match('/\sstyle\s*=\s*(["\'])(.*?)\1/s', $attrs, $s) === 1) {
            $existing = rtrim(trim($s[2]), ';');
            $merged = str_replace($s[0], ' style=' . $s[1] . ($existing === '' ? '' : $existing . '; ') . $css . $s[1], $attrs);
        } else {
            $merged = rtrim($attrs, ' /') . ' style="' . $css . '"' . (str_ends_with(rtrim($attrs), '/') ? ' /' : '');
        }
        $tag = '<' . $m[1][0] . $merged . '>';

        return substr($html, 0, $start) . $tag . substr($html, $start + strlen($whole));
    }
}
