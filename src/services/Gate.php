<?php

namespace BisonDigital\VariflowBuilder\Craft\services;

use BisonDigital\VariflowBuilder\Library\Design\DesignFile;
use BisonDigital\VariflowBuilder\Library\Tokens\DesignTokens;
use BisonDigital\VariflowBuilder\Library\Tokens\IntegrationTokens;
use BisonDigital\VariflowBuilder\Library\Tokens\TokenSource;
use BisonDigital\VariflowBuilder\Library\Version;
use Craft;

/**
 * Builder's only door into Variflow Tokens for Craft: the plugin's `integration` component (its
 * Integration API), after checking Tokens is installed and its API is new enough. Builder names no
 * Tokens class; it finds the plugin by handle.
 *
 * S3 (EE's TokensGate, S1): Builder works with or without Tokens. When the Tokens plugin isn't
 * installed, a site's design values come from the design file (templates/_sections/design.json,
 * DesignTokens). When it is, Tokens is the source, and a Tokens that's disabled, too old or not
 * ready is still a problem: no silent fallback.
 */
final class Gate
{
    public const TOKENS = 'variflow';
    public const MODE_TOKENS = 'tokens';
    public const MODE_DESIGN = 'design';

    /** @var array<int, DesignTokens> per request */
    private static array $designs = [];

    /** Is the Tokens plugin installed (enabled or not)? */
    public static function installed(): bool
    {
        return Craft::$app->getPlugins()->isPluginInstalled(self::TOKENS);
    }

    /** Where a site's design values come from: Variflow Tokens, or the design file. */
    public static function mode(int $siteId = 0): string
    {
        return self::installed() ? self::MODE_TOKENS : self::MODE_DESIGN;
    }

    /** Tokens' Integration service, or null when Tokens isn't installed and enabled. */
    public static function service(): ?object
    {
        $plugins = Craft::$app->getPlugins();
        if (! $plugins->isPluginInstalled(self::TOKENS) || ! $plugins->isPluginEnabled(self::TOKENS)) {
            return null;
        }
        $plugin = $plugins->getPlugin(self::TOKENS);

        return $plugin !== null && $plugin->has('integration') ? $plugin->get('integration') : null;
    }

    /** The design file's path (it may not exist): templates/_sections/design.json, the same for every site. */
    public static function designPath(int $siteId = 0): string
    {
        return Parts::folder() . '/' . DesignFile::FILE;
    }

    /** The design file as a TokenSource (Builder's defaults when there's no file). */
    public static function design(int $siteId = 0): DesignTokens
    {
        if (! isset(self::$designs[$siteId])) {
            $path = self::designPath($siteId);
            $json = is_file($path) ? file_get_contents($path) : null;
            self::$designs[$siteId] = new DesignTokens(DesignFile::read($json === false ? null : $json));
        }

        return self::$designs[$siteId];
    }

    /** Forget the design files read this request (after the CP writes one). */
    public static function reset(): void
    {
        self::$designs = [];
    }

    /** Why Builder can't use its design source for this site, or null. Without Tokens: never. */
    public static function problem(int $siteId): ?string
    {
        if (! self::installed()) {
            return null;
        }
        $api = self::service();
        if ($api === null) {
            return 'Variflow Tokens is installed but disabled. Enable it (Settings › Plugins), or uninstall it to use Builder with templates/_sections/design.json instead.';
        }
        $version = IntegrationTokens::apiVersion($api);
        if ($version < Version::MIN_TOKENS_API) {
            return sprintf('Variflow Builder needs Variflow Tokens\' Integration API %d or later; this site has %d. Update Variflow Tokens.', Version::MIN_TOKENS_API, $version);
        }
        try {
            $reason = $api->reason($siteId);
        } catch (\Throwable $e) {
            $reason = 'Variflow Tokens couldn\'t answer (' . $e->getMessage() . '). Run php craft up, then try again.';
        }

        return $reason === null ? null : 'Variflow Builder needs Variflow Tokens to be ready: ' . $reason;
    }

    /** A site's design values: the live build, or the design file without Tokens; null when problem() isn't null. */
    public static function tokens(int $siteId): ?TokenSource
    {
        if (! self::installed()) {
            return self::design($siteId);
        }

        return self::problem($siteId) === null ? new IntegrationTokens(self::service(), $siteId) : null;
    }
}
