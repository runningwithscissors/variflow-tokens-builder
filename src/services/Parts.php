<?php

namespace BisonDigital\VariflowBuilder\Craft\services;

use BisonDigital\VariflowBuilder\Craft\content\CraftContentLookup;
use BisonDigital\VariflowBuilder\Library\Parts\Loader;
use BisonDigital\VariflowBuilder\Library\Parts\PartialSyntax;
use BisonDigital\VariflowBuilder\Library\Parts\Spacing;
use BisonDigital\VariflowBuilder\Library\Verify\Verifier;
use BisonDigital\VariflowBuilder\Library\Verify\VerifyResult;
use Craft;
use craft\base\Component;
use craft\models\Site;

/**
 * Parts ($plugin->parts): the site's sections, components and patterns in templates/_sections/
 * (Twig partials beside the same JSON schemas as EE's), read by the shared Loader, and verified
 * against the live token build.
 *
 * config/variflow-builder.php: maxDepth (default 3), spacing (the token group for every
 * component's Space above and below, or null).
 */
class Parts extends Component
{
    public const DEFAULT_MAX_DEPTH = 3;

    private ?Loader $loader = null;

    public function loader(): Loader
    {
        if ($this->loader === null) {
            $config = self::config();
            $this->loader = new Loader(
                self::folder(),
                max(1, (int) ($config['maxDepth'] ?? self::DEFAULT_MAX_DEPTH)),
                // Saved patterns (Builder › Patterns) beside the pattern files, per site.
                static function (string $handle): array {
                    $site = Craft::$app->getSites()->getSiteByHandle($handle);

                    return $site === null ? [] : \BisonDigital\VariflowBuilder\Craft\Plugin::getInstance()->patterns->store()->all((int) $site->id);
                },
                self::spacing(),
                PartialSyntax::twig(),
                static fn (string $site): string => self::folder(),
            );
        }

        return $this->loader;
    }

    /**
     * The token group behind components' Space above and below, from config's `spacing`: unset
     * (null) is the default group; false, '' or 'n' turn it off. (The shared Spacing::group() reads
     * EE's convention, where false means unset; in a Craft PHP config file false means off.)
     */
    public static function spacing(): ?string
    {
        return self::spacingFrom(self::config()['spacing'] ?? null);
    }

    /** spacing()'s reading of a config value. */
    public static function spacingFrom(mixed $value): ?string
    {
        return $value === false ? null : Spacing::group($value);
    }

    /** templates/_sections: the same folder for every site. */
    public static function folder(): string
    {
        return rtrim((string) Craft::getAlias('@templates'), '/') . '/' . Loader::FOLDER;
    }

    /** @return array<string, mixed> */
    public static function config(): array
    {
        $config = Craft::$app->getConfig()->getConfigFromFile('variflow-builder');

        return is_array($config) ? $config : [];
    }

    /** Verify one site's parts (null: the primary site). Read-only. */
    public function verify(?Site $site = null, bool $fresh = false): VerifyResult
    {
        $site ??= Craft::$app->getSites()->getPrimarySite();
        if ($fresh) {
            $this->loader()->reset();
        }
        $tokens = Gate::tokens((int) $site->id);

        return $this->verifyWith($site, $tokens, $tokens === null ? Gate::problem((int) $site->id) : null);
    }

    /** Verify one site's parts against a given design source (use-tokens checks the token build before switching). */
    public function verifyWith(Site $site, ?\BisonDigital\VariflowBuilder\Library\Tokens\TokenSource $tokens, ?string $problem): VerifyResult
    {
        return (new Verifier($this->loader(), new CraftContentLookup((int) $site->id), new \BisonDigital\VariflowBuilder\Craft\editor\CraftThumbnails((int) $site->id)))->verify((int) $site->id, (string) $site->handle, $tokens, $problem);
    }

    /** A site by ID or handle; null for the primary site. */
    public static function site(int|string|null $site): Site
    {
        $sites = Craft::$app->getSites();
        if ($site === null || $site === '') {
            return $sites->getPrimarySite();
        }
        $found = is_int($site) || ctype_digit((string) $site) ? $sites->getSiteById((int) $site) : $sites->getSiteByHandle((string) $site);
        if ($found === null) {
            throw new \InvalidArgumentException(sprintf('There\'s no site "%s". Sites: %s.', $site, implode(', ', array_map(fn (Site $s) => $s->id . ' (' . $s->handle . ')', $sites->getAllSites()))));
        }

        return $found;
    }
}
