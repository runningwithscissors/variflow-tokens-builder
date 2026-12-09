<?php

namespace BisonDigital\VariflowBuilder\Craft\console\controllers;

use BisonDigital\VariflowBuilder\Craft\services\Gate;
use BisonDigital\VariflowBuilder\Craft\services\Parts;
use BisonDigital\VariflowBuilder\Library\Edit\StarterKit;
use Craft;
use craft\console\Controller;
use craft\helpers\Console;
use yii\console\ExitCode;

/**
 * S3 (EE's variflow:builder:starter): copies Builder's starter kit (the plugin's starter/ folder)
 * into the site: ten parts (JSON schemas and Twig partials) and design.json into
 * templates/_sections, and a plain stylesheet into the web root's css folder (or --css). Nothing
 * is overwritten unless --force; a file that's already the same is skipped.
 *
 *   php craft variflow-builder/starter [--css=<file>] [--force]
 */
class StarterController extends Controller
{
    public $defaultAction = 'index';

    /** @var string|null Where to write the stylesheet (default: <web root>/css/builder-starter.css). */
    public $css = null;

    /** @var bool Overwrite files that are there and differ. */
    public $force = false;

    public function options($actionID): array
    {
        return array_merge(parent::options($actionID), ['css', 'force']);
    }

    /** Copy the starter parts, design file and stylesheet into the site. */
    public function actionIndex(): int
    {
        $css = (string) ($this->css ?: rtrim((string) Craft::getAlias('@webroot'), '/') . '/css/' . StarterKit::CSS);
        $kit = new StarterKit(dirname(__DIR__, 3) . '/starter');
        try {
            $plan = $kit->plan(Parts::folder(), $css);
        } catch (\RuntimeException $e) {
            $this->stderr($e->getMessage() . "\n", Console::FG_RED);

            return ExitCode::UNSPECIFIED_ERROR;
        }
        $force = (bool) $this->force;
        if ($plan->conflicts !== [] && ! $force) {
            $this->stderr("These files are there and differ from the starter kit's, so nothing was copied. Move them, or run again with --force to overwrite them:\n", Console::FG_RED);
            foreach ($plan->conflicts as $file) {
                $this->stderr('  ' . $file . "\n");
            }

            return ExitCode::UNSPECIFIED_ERROR;
        }
        try {
            $written = $kit->apply($plan, $force);
        } catch (\RuntimeException $e) {
            $this->stderr($e->getMessage() . "\n", Console::FG_RED);

            return ExitCode::UNSPECIFIED_ERROR;
        }
        $this->stdout(sprintf("Copied %d file%s (%d already the same).\n", count($written), count($written) === 1 ? '' : 's', count($plan->same)));
        foreach ($written as $file) {
            $this->stdout('  ' . $file . "\n");
        }
        $this->stdout("\nNext: in the <head> of the templates that show Builder pages, add\n");
        $this->stdout('  <link rel="stylesheet" href="/css/' . basename($css) . "\">\n");
        $this->stdout("  {{ variflowBuilderCss() }}\n");
        $this->stdout("Change the schemes, styles, values and motion in Variflow Builder › Design.\n");
        if (Gate::waiting()) {
            $this->stdout("\nNote: Variflow Tokens is installed, but Builder keeps using design.json until you run php craft variflow-builder/use-tokens, which checks the parts against the token build before switching.\n");
        } elseif (Gate::mode() === Gate::MODE_TOKENS) {
            $this->stdout("\nNote: Variflow Tokens is installed, so Builder uses your token build, not design.json. The starter parts need its schemes (light, tint, dark, brand), button and card variants, the groups space, color.accent and radius, and the motion presets rise, fade, pop and lift; run php craft variflow-builder/verify to see what's missing. Use {{ variflowCss() }} and {{ variflowMotionCss() }} for the token CSS and motion.\n");
        }
        $this->stdout("Then run php craft variflow-builder/verify to check the parts.\n");

        return ExitCode::OK;
    }
}
