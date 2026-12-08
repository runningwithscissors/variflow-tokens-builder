<?php

namespace BisonDigital\VariflowBuilder\Craft;

use BisonDigital\VariflowBuilder\Craft\fields\BuilderField;
use BisonDigital\VariflowBuilder\Craft\services\Editor;
use BisonDigital\VariflowBuilder\Craft\services\Gate;
use BisonDigital\VariflowBuilder\Craft\services\Pages;
use BisonDigital\VariflowBuilder\Craft\services\PartEditor;
use BisonDigital\VariflowBuilder\Craft\services\Parts;
use BisonDigital\VariflowBuilder\Craft\services\Patterns;
use Craft;
use craft\base\Plugin as BasePlugin;
use craft\events\RegisterComponentTypesEvent;
use craft\events\RegisterUrlRulesEvent;
use craft\events\RegisterUserPermissionsEvent;
use craft\services\Fields;
use craft\services\UserPermissions;
use craft\web\UrlManager;
use craft\web\twig\variables\CraftVariable;
use BisonDigital\VariflowBuilder\Craft\twig\Extension;
use BisonDigital\VariflowBuilder\Craft\variables\BuilderVariable;
use yii\base\Event;

require_once __DIR__ . '/integration-aliases.php';

/**
 * Variflow Builder for Craft CMS: pages built from sections, layouts and components whose looks
 * come from Variflow Tokens, or without it from templates/_sections/design.json (S3). The parts
 * model, validation and rendering are the ExpressionEngine add-on's Library (lib/builder-library);
 * this plugin is the Craft glue.
 *
 * @property-read Parts $parts
 * @property-read Pages $pages
 * @property-read Editor $editor
 * @property-read Patterns $patterns
 * @property-read PartEditor $partEditor
 */
class Plugin extends BasePlugin
{
    /** Builder › Parts (with accessPlugin-variflow-builder). */
    public const PERMISSION_PARTS = 'variflowBuilder-viewParts';

    /** Save patterns from the editor and manage them on Builder › Patterns (admins always may). */
    public const PERMISSION_PATTERNS = 'variflowBuilder-savePatterns';

    public string $schemaVersion = '1.0.2';

    public bool $hasCpSection = true;

    public bool $hasCpSettings = false;

    public static function config(): array
    {
        return [
            'components' => [
                'parts' => Parts::class,
                'pages' => Pages::class,
                'editor' => Editor::class,
                'patterns' => Patterns::class,
                'partEditor' => PartEditor::class,
            ],
        ];
    }

    public function init(): void
    {
        parent::init();

        Event::on(Fields::class, Fields::EVENT_REGISTER_FIELD_TYPES, static function (RegisterComponentTypesEvent $event): void {
            $event->types[] = BuilderField::class;
        });
        // Builder's content source for Variflow Tokens (usage, the build guard, renames), on Tokens'
        // usage component by its event's name: Builder names no Tokens class.
        Craft::$app->onInit(function (): void {
            $tokens = Craft::$app->getPlugins()->getPlugin(Gate::TOKENS);
            if ($tokens === null || ! $tokens->has('usage')) {
                return;
            }
            $tokens->get('usage')->on('registerContentSources', function ($event): void {
                // Never the thing that breaks Tokens: a failure only leaves Builder's source out.
                try {
                    $event->registrar->add($this->pages->source());
                } catch (\Throwable $e) {
                    Craft::error('Variflow Builder: registering its content source failed: ' . $e->getMessage(), 'variflow-builder');
                }
            });
        });
        Craft::$app->getView()->registerTwigExtension(new Extension());
        Event::on(CraftVariable::class, CraftVariable::EVENT_INIT, static function (Event $event): void {
            $event->sender->set('variflowBuilder', BuilderVariable::class);
        });
        Event::on(UrlManager::class, UrlManager::EVENT_REGISTER_CP_URL_RULES, static function (RegisterUrlRulesEvent $event): void {
            $event->rules['variflow-builder'] = 'variflow-builder/parts/index';
            $event->rules['variflow-builder/parts'] = 'variflow-builder/parts/index';
            $event->rules['variflow-builder/parts/new'] = 'variflow-builder/parts/new';
            $event->rules['variflow-builder/parts/<kind:section|component>/<name:[a-z][a-z0-9_]*>'] = 'variflow-builder/parts/edit';
            $event->rules['variflow-builder/parts/<kind:section|component>/<name:[a-z][a-z0-9_]*>/revisions'] = 'variflow-builder/parts/revisions';
            $event->rules['variflow-builder/parts/<kind:section|component>/<name:[a-z][a-z0-9_]*>/delete'] = 'variflow-builder/parts/delete';
            $event->rules['variflow-builder/patterns'] = 'variflow-builder/patterns/index';
            $event->rules['variflow-builder/patterns/<id:\d+>'] = 'variflow-builder/patterns/edit';
            $event->rules['variflow-builder/patterns/<id:\d+>/delete'] = 'variflow-builder/patterns/delete';
            $event->rules['variflow-builder/patterns/<id:\d+>/tree'] = 'variflow-builder/patterns/tree';
            $event->rules['variflow-builder/design'] = 'variflow-builder/design/index';
            $event->rules['variflow-builder/docs'] = 'variflow-builder/docs/index';
            $event->rules['variflow-builder/docs/<page:[a-z0-9-]+>'] = 'variflow-builder/docs/index';
        });
        Event::on(UserPermissions::class, UserPermissions::EVENT_REGISTER_PERMISSIONS, static function (RegisterUserPermissionsEvent $event): void {
            $event->permissions[] = [
                'heading' => 'Variflow Builder',
                'permissions' => [
                    self::PERMISSION_PARTS => [
                        'label' => 'View parts and verify them',
                        'nested' => [
                            PartEditor::PERMISSIONS['edit'] => ['label' => 'Edit parts (their settings and Twig templates)'],
                            PartEditor::PERMISSIONS['create'] => ['label' => 'Create parts'],
                            PartEditor::PERMISSIONS['delete'] => ['label' => 'Delete parts'],
                        ],
                    ],
                    self::PERMISSION_PATTERNS => ['label' => 'Save patterns from the page editor, and manage them'],
                ],
            ];
        });
    }

    /**
     * Builder installs without Variflow Tokens (it uses the design file), or on a working one
     * (enabled, its API new enough, a live build for the primary site), as the EE add-on does.
     */
    protected function beforeInstall(): void
    {
        $problem = Gate::problem((int) Craft::$app->getSites()->getPrimarySite()->id);
        if ($problem !== null) {
            throw new \RuntimeException($problem);
        }
    }

    public function getCpNavItem(): ?array
    {
        $item = parent::getCpNavItem();
        $item['label'] = 'Variflow Builder';
        $item['subnav'] = [
            'parts' => ['label' => 'Parts', 'url' => 'variflow-builder/parts'],
            'patterns' => ['label' => 'Saved patterns', 'url' => 'variflow-builder/patterns'],
        ];
        // S3b: Builder › Design edits design.json, so only without Variflow Tokens (EE's Sidebar).
        if (Gate::mode() === Gate::MODE_DESIGN) {
            $item['subnav']['design'] = ['label' => 'Design', 'url' => 'variflow-builder/design'];
        }
        $item['subnav']['docs'] = ['label' => 'Docs', 'url' => 'variflow-builder/docs'];

        return $item;
    }
}
