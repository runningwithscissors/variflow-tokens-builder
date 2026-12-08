<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Install;

use BisonDigital\VariflowBuilder\Library\Version;

/**
 * Builder installs with or without Variflow Tokens (S1: without it, a site's design values come
 * from its design file). With Tokens, it needs a working Tokens 1.3: its own update run (so EE has
 * 1.3.0 or later in its module row), its Integration API at version 3 or later (grid() and
 * variants()), and ready() for the site. Pure, so tests cover every branch;
 * upd.variflow_builder.php gathers the facts from EE.
 */
final class InstallGuard
{
    /**
     * Why Builder can't install, or null when it can: with no Tokens, or a working one.
     *
     * @param bool        $tokensInstalled Variflow Tokens is installed (not just its files present); when it isn't, Builder uses the design file
     * @param int|null    $apiVersion      Integration::API_VERSION, or null when the service is missing
     * @param string|null $notReady        Integration::reason() for the site, null when ready()
     * @param string|null $installed       Tokens' version as EE has it installed (its module row), null when unknown
     * @param string|null $files           Tokens' version in its files (addon.setup.php), null when unknown
     */
    public static function problem(bool $tokensInstalled, ?int $apiVersion, ?string $notReady, ?string $installed = null, ?string $files = null): ?string
    {
        if (! $tokensInstalled) {
            return null;   // S1: the design file
        }
        if ($installed !== null && version_compare($installed, Version::MIN_TOKENS, '<')) {
            if ($files !== null && version_compare($files, $installed, '>')) {
                return sprintf('Variflow Builder needs Variflow Tokens %s or later. Its files are %s, but its update hasn\'t run (EE has %s installed). Run the update in Add-Ons, then install Builder.', Version::MIN_TOKENS, $files, $installed);
            }

            return sprintf('Variflow Builder needs Variflow Tokens %s or later; this site has %s. Update Variflow Tokens, then install Builder.', Version::MIN_TOKENS, $installed);
        }
        if ($apiVersion === null) {
            return 'Variflow Builder needs Variflow Tokens 1.3 or later, but this Variflow Tokens has no Integration API. Update Variflow Tokens, then install Builder.';
        }
        if ($apiVersion < Version::MIN_TOKENS_API) {
            return sprintf('Variflow Builder needs Variflow Tokens 1.3 or later (Integration API %d; this site has API %d). Update Variflow Tokens, then install Builder.', Version::MIN_TOKENS_API, $apiVersion);
        }
        if ($notReady !== null) {
            return 'Variflow Builder needs Variflow Tokens to be ready: ' . $notReady;
        }

        return null;
    }
}
