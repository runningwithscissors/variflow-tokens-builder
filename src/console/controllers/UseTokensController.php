<?php

namespace BisonDigital\VariflowBuilder\Craft\console\controllers;

use BisonDigital\VariflowBuilder\Craft\Plugin;
use BisonDigital\VariflowBuilder\Craft\services\Gate;
use BisonDigital\VariflowBuilder\Library\Verify\ReportFormatter;
use Craft;
use craft\console\Controller;
use craft\helpers\Console;
use yii\console\ExitCode;

/**
 * Switch a site that started without Variflow Tokens (it has templates/_sections/design.json) to
 * Tokens. Installing Tokens doesn't switch it: the parts and saved pages name the design file's
 * schemes, variants and values, and the token build may not have them yet. This checks the parts
 * and stored pages against the live token build of every site first, and switches only when
 * nothing would break (or with --force). `use-tokens/design` switches back.
 *
 *   php craft variflow-builder/use-tokens [--force]
 *   php craft variflow-builder/use-tokens/design
 */
class UseTokensController extends Controller
{
    public $defaultAction = 'index';

    /** @var bool Switch even when the check finds problems. */
    public $force = false;

    public function options($actionID): array
    {
        return array_merge(parent::options($actionID), $actionID === 'index' ? ['force'] : []);
    }

    /** Check the parts against the token build, then use Variflow Tokens instead of design.json. */
    public function actionIndex(): int
    {
        if (! Gate::installed()) {
            $this->stderr("Variflow Tokens isn't installed. Install it, run php craft variflow/init and php craft variflow/build, then run this again.\n", Console::FG_RED);

            return ExitCode::UNSPECIFIED_ERROR;
        }
        if (Gate::usesTokens()) {
            $this->stdout("Builder already uses Variflow Tokens.\n");

            return ExitCode::OK;
        }
        $failed = false;
        foreach (Craft::$app->getSites()->getAllSites() as $site) {
            $why = null;
            $tokens = Gate::tokenBuild((int) $site->id, $why);
            if ($tokens === null) {
                $this->stderr("{$site->handle}: Variflow Tokens isn't ready: {$why}\n", Console::FG_RED);
                $failed = true;
                continue;
            }
            $result = Plugin::getInstance()->parts->verifyWith($site, $tokens, null);
            $lines = (new ReportFormatter())->lines($result, false);
            if ($result->exitCode(false) !== 0) {
                $failed = true;
                $this->stderr("{$site->handle}: against the token build, the parts and pages have problems:\n", Console::FG_RED);
                foreach ($lines as $line) {
                    $this->stderr('  ' . $line . "\n");
                }
            } else {
                $this->stdout("{$site->handle}: the parts and pages check clean against the token build.\n", Console::FG_GREEN);
            }
        }
        if ($failed && ! $this->force) {
            $this->stderr("\nNothing changed: Builder still uses templates/_sections/design.json. Add what's missing to the token file (schemes, variants, groups and motion presets the parts name), run php craft variflow/build, then run this again. Or run with --force to switch anyway; pages that name something the build lacks won't save until they're fixed.\n", Console::FG_RED);

            return ExitCode::UNSPECIFIED_ERROR;
        }
        if (! $this->setSource(Gate::MODE_TOKENS)) {
            return ExitCode::UNSPECIFIED_ERROR;
        }
        $this->stdout("\nBuilder now uses Variflow Tokens. In your templates, keep {{ variflowBuilderCss() }} (it now outputs the layout CSS only) and add {{ variflowCss() }} and {{ variflowMotionCss() }} for the token CSS and motion. design.json is no longer read; keep it to switch back, or delete it.\n");
        $this->stdout("To go back: php craft variflow-builder/use-tokens/design\n");

        return ExitCode::OK;
    }

    /** Go back to templates/_sections/design.json (it must still be there). */
    public function actionDesign(): int
    {
        if (! Gate::switched()) {
            $this->stdout(Gate::usesTokens() ? "There's no templates/_sections/design.json, so Builder uses Variflow Tokens. Run php craft variflow-builder/starter or create it in Builder › Design first.\n" : "Builder already uses templates/_sections/design.json.\n");

            return ExitCode::OK;
        }
        if (! $this->setSource(null)) {
            return ExitCode::UNSPECIFIED_ERROR;
        }
        $this->stdout(is_file(Gate::designPath()) ? "Builder uses templates/_sections/design.json again.\n" : "Switched back, but there's no templates/_sections/design.json, so Builder still uses Variflow Tokens.\n");

        return ExitCode::OK;
    }

    private function setSource(?string $source): bool
    {
        if (! Craft::$app->getConfig()->getGeneral()->allowAdminChanges) {
            $this->stderr("Admin changes are off in this environment (allowAdminChanges). Run this where they're on and deploy the project config.\n", Console::FG_RED);

            return false;
        }
        $config = Craft::$app->getProjectConfig();
        $source === null ? $config->remove(Gate::SOURCE_KEY, 'Variflow Builder: use design.json') : $config->set(Gate::SOURCE_KEY, $source, 'Variflow Builder: use Variflow Tokens');

        return true;
    }
}
