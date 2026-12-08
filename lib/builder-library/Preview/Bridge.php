<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Preview;

/**
 * The live canvas's bridge script, as the preview page carries it (B3). The editor opens a
 * canvas with a token of its own (random, per editor session) posted with the Live Preview
 * request as `vfb_bridge`; the page then carries
 *
 *   <script src="…/vfb-bridge.js" data-vfb-bridge data-origin="https://cp.example" data-token="…"></script>
 *
 * and the script talks only to that origin, only with that token (postMessage both ways). It's
 * never output without a valid token, and only in a CP member's Live Preview (Service\Pages).
 */
final class Bridge
{
    public const FIELD = 'vfb_bridge';

    /** The posted token, when it's one the editor makes (24–128 URL-safe characters), else null. */
    public static function token(mixed $posted): ?string
    {
        return is_string($posted) && preg_match('/^[A-Za-z0-9_-]{24,128}$/', $posted) === 1 ? $posted : null;
    }

    /**
     * The editor's origin, scheme://host[:port]: the first candidate that is one (the request's
     * Origin header, EE's `from`, the control panel URL).
     */
    public static function origin(?string ...$candidates): ?string
    {
        foreach ($candidates as $c) {
            if ($c === null || trim($c) === '') {
                continue;
            }
            $parts = parse_url(trim($c));
            if (! is_array($parts) || ! isset($parts['scheme'], $parts['host']) || ! in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
                continue;
            }
            $host = strtolower($parts['host']);
            if (str_contains($host, ':') && ! str_starts_with($host, '[')) {
                $host = '[' . $host . ']';
            }

            return strtolower($parts['scheme']) . '://' . $host . (isset($parts['port']) ? ':' . (int) $parts['port'] : '');
        }

        return null;
    }

    /**
     * The script tag, or "" without a script URL, an origin or a token. The script is a file
     * (themes/user/variflow_builder/build/vfb-bridge.js) rather than inline, so EE's template
     * parser, which runs over the field's output afterwards, never reads it.
     */
    public static function tag(?string $src, ?string $origin, ?string $token): string
    {
        if ($src === null || trim($src) === '' || $origin === null || self::token($token) === null) {
            return '';
        }
        $attr = fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');

        return '<script src="' . $attr($src) . '" data-vfb-bridge data-origin="' . $attr($origin) . '" data-token="' . $attr((string) $token) . '"></script>';
    }
}
