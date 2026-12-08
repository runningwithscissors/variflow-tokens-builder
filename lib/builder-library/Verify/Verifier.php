<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Verify;

use BisonDigital\VariflowBuilder\Library\Parts\ContentLookup;
use BisonDigital\VariflowBuilder\Library\Parts\LiveChecker;
use BisonDigital\VariflowBuilder\Library\Parts\Loader;
use BisonDigital\VariflowBuilder\Library\Parts\ThumbnailFiles;
use BisonDigital\VariflowBuilder\Library\Parts\Thumbnails;
use BisonDigital\VariflowBuilder\Library\Tokens\DesignTokens;
use BisonDigital\VariflowBuilder\Library\Tokens\TokenSource;

/**
 * Both passes for one site: the loader's structural one, then LiveChecker against the live build
 * (S1: or design.json, whose own problems come first, when Tokens isn't installed).
 * B9: with the site's files ($thumbnails), the parts' and patterns' thumbnails too (warnings).
 */
final class Verifier
{
    public function __construct(private readonly Loader $loader, private readonly ContentLookup $content, private readonly ?ThumbnailFiles $thumbnails = null)
    {
    }

    /**
     * @param TokenSource|null $tokens null with $cantRun when Tokens isn't ready for this site
     */
    public function verify(int $siteId, string $site, ?TokenSource $tokens, ?string $cantRun = null): VerifyResult
    {
        if ($tokens === null) {
            return VerifyResult::cantRun($siteId, $site, $cantRun ?? 'Variflow Tokens isn\'t ready for this site.');
        }
        $set = $this->loader->load($site);
        if (! $set->exists) {
            return new VerifyResult($siteId, $site, $set);
        }

        $issues = (new LiveChecker($tokens, $this->content, $this->loader->maxDepth()))->check($set);
        // S1: without Tokens, design.json's own problems are the site's too.
        if ($tokens instanceof DesignTokens) {
            $issues = array_merge($tokens->design->issues, $issues);
        }
        if ($this->thumbnails !== null) {
            $issues = array_merge($issues, (new Thumbnails($this->thumbnails))->issues($set));
        }

        // M3: motion controls need Tokens 1.5 (Integration API 7); below it they're hidden.
        $notes = [];
        if ($tokens->motion() === null) {
            $motion = array_filter($set->parts, fn ($p) => array_filter($p->controls, fn ($c) => $c->isMotion()) !== []);
            if ($motion !== [] && $tokens instanceof DesignTokens) {
                $notes[] = sprintf('%d part%s offer%s motion (entrance, hover or stagger). design.json has no motion presets, so editors don\'t see those controls and pages output no motion. Add "motion" to design.json (the guide: Without Variflow Tokens).', count($motion), count($motion) === 1 ? '' : 's', count($motion) === 1 ? 's' : '');
            } elseif ($motion !== []) {
                $notes[] = sprintf('%d part%s offer%s motion (entrance, hover or stagger), which needs Variflow Tokens 1.5 or later (Integration API 7). Until Tokens is updated, editors don\'t see those controls and pages output no motion.', count($motion), count($motion) === 1 ? '' : 's', count($motion) === 1 ? 's' : '');
            }
        }

        return new VerifyResult($siteId, $site, $set->with($issues), null, $notes);
    }
}
