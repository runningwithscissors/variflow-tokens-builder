<?php

namespace BisonDigital\VariflowBuilder\Craft\services;

use BisonDigital\VariflowBuilder\Craft\content\CraftContentLookup;
use BisonDigital\VariflowBuilder\Craft\content\CraftEntries;
use BisonDigital\VariflowBuilder\Craft\content\CraftImages;
use BisonDigital\VariflowBuilder\Craft\content\CraftTreeStore;
use BisonDigital\VariflowBuilder\Craft\Plugin;
use BisonDigital\VariflowBuilder\Craft\render\TwigEngine;
use BisonDigital\VariflowBuilder\Library\Content\BuilderSource;
use BisonDigital\VariflowBuilder\Library\Page\FieldSettings;
use BisonDigital\VariflowBuilder\Library\Page\LicencePolicy;
use BisonDigital\VariflowBuilder\Library\Page\PageValidator;
use BisonDigital\VariflowBuilder\Library\Parts\Issue;
use BisonDigital\VariflowBuilder\Library\Parts\PartSet;
use BisonDigital\VariflowBuilder\Library\Render\FieldValues;
use BisonDigital\VariflowBuilder\Library\Render\Partials;
use BisonDigital\VariflowBuilder\Library\Render\Renderer;
use BisonDigital\VariflowBuilder\Library\Tokens\TokenSource;
use Craft;
use craft\base\Component;
use craft\helpers\HtmlPurifier;

/**
 * Builder pages in Craft ($plugin->pages), as EE's Pages service: a site's parts, validating a
 * tree for a field, rendering, and keeping Variflow Tokens' usage current. Parts, partials and
 * the token source are read once per site per request.
 */
class Pages extends Component
{
    /** @var array<int, ?TokenSource> */
    private array $tokens = [];

    /** @var array<int, Partials> */
    private array $partials = [];

    private ?BuilderSource $source = null;

    private ?TwigEngine $engine = null;

    public function parts(int $siteId): PartSet
    {
        $site = Craft::$app->getSites()->getSiteById($siteId) ?? throw new \InvalidArgumentException(sprintf('There\'s no site %d.', $siteId));

        return Plugin::getInstance()->parts->loader()->load((string) $site->handle);
    }

    public function tokens(int $siteId): ?TokenSource
    {
        if (! array_key_exists($siteId, $this->tokens)) {
            $this->tokens[$siteId] = Gate::tokens($siteId);
        }

        return $this->tokens[$siteId];
    }

    /**
     * Everything a save must pass, with node-named messages.
     *
     * @return list<Issue>
     */
    public function validatePage(array $tree, FieldSettings $settings, ?array $previous, int $siteId): array
    {
        return (new PageValidator($this->parts($siteId), $settings, $this->tokens($siteId), new CraftContentLookup($siteId), self::licence()))->validate($tree, $previous);
    }

    /** Licensing is the Plugin Store's: nothing in a page is locked by Builder itself. */
    public static function licence(): LicencePolicy
    {
        return new LicencePolicy(LicencePolicy::LICENSED);
    }

    public function renderer(int $siteId, bool $preview = false, string $where = '', ?int $maxDepth = null): Renderer
    {
        $set = $this->parts($siteId);
        $this->engine ??= new TwigEngine();
        $loader = Plugin::getInstance()->parts->loader();
        $this->partials[$siteId] ??= new Partials($set->folder, $this->engine, $loader->syntax());

        return new Renderer(
            $set,
            $this->partials[$siteId],
            $this->engine,
            $this->tokens($siteId),
            new CraftEntries($siteId),
            new CraftImages($siteId),
            static fn (string $message) => self::log($message),
            $preview,
            $maxDepth ?? $loader->maxDepth(),
            new CraftContentLookup($siteId),
            // Rich text through Craft's HTML Purifier (EE: its XSS clean).
            static fn (string $html): string => HtmlPurifier::process($html),
            $where,
        );
    }

    /** Builder's content source for Variflow Tokens. */
    public function source(): BuilderSource
    {
        return $this->source ??= new BuilderSource(new CraftTreeStore(), function (int $siteId): ?PartSet {
            try {
                return $this->parts($siteId);
            } catch (\Throwable) {
                return null;
            }
        });
    }

    /** After a save: replace the entry's usage rows in Tokens' index with what the page holds now. */
    public function recordUsage(int $siteId, int $entryId, int $fieldId, string $title, array $tree): void
    {
        if ($entryId < 1 || ($api = Gate::service()) === null) {
            return;
        }
        try {
            $api->recordUsage(BuilderSource::NAME, $siteId, $entryId, $this->source()->pageCells($siteId, $entryId, $fieldId, $title, $tree));
        } catch (\Throwable $e) {
            self::log('recording usage failed: ' . $e->getMessage());
        }
    }

    public static function log(string $message): void
    {
        Craft::warning($message, 'variflow-builder');
    }
}
