<?php

namespace BisonDigital\VariflowBuilder\Craft\console\controllers;

use BisonDigital\VariflowBuilder\Craft\Plugin;
use BisonDigital\VariflowBuilder\Craft\services\Parts;
use BisonDigital\VariflowBuilder\Library\Verify\ReportFormatter;
use BisonDigital\VariflowBuilder\Library\Verify\VerifyResult;
use craft\console\Controller;
use craft\helpers\Console;

/**
 * For deploy scripts, like variflow/verify: exit 0 when the parts are clean, 1 on problems
 * (warnings too with --strict), 2 when it can't run (Tokens not installed or not ready, no live
 * build, no such site). Reads files; writes nothing.
 *
 *   php craft variflow-builder/verify [--site=<handle|id>] [--json] [--strict]
 */
class VerifyController extends Controller
{
    public $defaultAction = 'index';

    /** @var string|null Site handle or ID (default: the primary site). */
    public $site = null;

    /** @var bool Print the result as JSON. */
    public $json = false;

    /** @var bool Fail on warnings too. */
    public $strict = false;

    public function options($actionID): array
    {
        return array_merge(parent::options($actionID), ['site', 'json', 'strict']);
    }

    /** Check the site's parts (templates/_sections) against their rules and the live token build. */
    public function actionIndex(): int
    {
        try {
            $result = Plugin::getInstance()->parts->verify(Parts::site($this->site));
        } catch (\InvalidArgumentException $e) {
            $result = VerifyResult::cantRun(0, (string) $this->site, $e->getMessage());
        }
        $strict = (bool) $this->strict;
        if ($this->json) {
            $this->stdout(json_encode($result->toArray($strict), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");

            return $result->exitCode($strict);
        }
        foreach ((new ReportFormatter())->lines($result, $strict) as $i => $line) {
            $i === 0 && $result->exitCode($strict) !== 0 ? $this->stderr($line . "\n", Console::FG_RED) : $this->stdout($line . "\n");
        }

        return $result->exitCode($strict);
    }
}
