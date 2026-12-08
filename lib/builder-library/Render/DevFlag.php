<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Render;

/**
 * ?vfb=off: render a page's hand-built markup instead of its Builder sections, to compare the
 * two. Development only: honoured on a dev host (localhost, 127.0.0.1, ::1, *.test, *.local,
 * *.localhost, *.ddev.site, *.lndo.site) or with $config['variflow_builder_dev'] = 'y', and never
 * otherwise, so a visitor can't switch a live site's pages.
 */
final class DevFlag
{
    public const PARAM = 'vfb';
    public const OFF = 'off';

    public static function isDevHost(string $host): bool
    {
        $host = strtolower(trim($host));
        if (str_starts_with($host, '[')) {
            $host = substr($host, 1, max(0, (int) strpos($host, ']') - 1));   // [::1]:8080
        } elseif (substr_count($host, ':') === 1) {
            $host = (string) preg_replace('/:\d+$/', '', $host);              // localhost:8080
        }
        if (in_array($host, ['localhost', '127.0.0.1', '::1'], true)) {
            return true;
        }
        foreach (['.test', '.local', '.localhost', '.ddev.site', '.lndo.site'] as $suffix) {
            if (str_ends_with($host, $suffix)) {
                return true;
            }
        }

        return false;
    }

    /** Whether this request asks for the hand-built version, and may. */
    public static function off(?string $param, string $host, bool $devConfig = false): bool
    {
        return $param === self::OFF && ($devConfig || self::isDevHost($host));
    }
}
