<?php

namespace BisonDigital\VariflowBuilder\Craft\fields;

use BisonDigital\VariflowBuilder\Craft\Plugin;
use BisonDigital\VariflowBuilder\Library\Page\FieldSettings;
use BisonDigital\VariflowBuilder\Library\Page\PageTree;
use BisonDigital\VariflowBuilder\Library\Page\SavePolicy;
use Craft;
use craft\base\ElementInterface;
use craft\base\Field;
use yii\db\Schema;
use craft\helpers\ElementHelper;
use craft\helpers\Html;
use craft\helpers\Json;

/**
 * The Variflow Builder field: a page of sections, layouts and components, stored as Builder's
 * tree (JSON, the same as EE's). Saving runs EE's checks (PageValidator) and its save policy:
 * refuse, drafts (content problems may save while the entry isn't live) or warn. After a save of
 * the canonical entry, the page's token references go to Variflow Tokens' usage index.
 *
 * The settings are EE's (FieldSettings keys, vfb_*), with EE's form (SettingsForm). The input is
 * <vfb-field>: the page editor (the shared components bundle) over services\Editor's endpoints.
 */
class BuilderField extends Field
{
    /** @var array<string, mixed> FieldSettings::toArray() */
    public array $builder = [];

    /**
     * A page per site by default: a page's tokens are its site's live build, and sites may have
     * different token files. Shared across sites, a page must pass on every one of them.
     */
    public string $translationMethod = self::TRANSLATION_METHOD_SITE;

    public static function displayName(): string
    {
        return 'Variflow Builder';
    }

    public static function icon(): string
    {
        return 'table-layout';
    }

    public static function phpType(): string
    {
        return PageValue::class;
    }

    public static function dbType(): string
    {
        return Schema::TYPE_JSON;
    }

    public function fieldSettings(): FieldSettings
    {
        $depth = (int) (\BisonDigital\VariflowBuilder\Craft\services\Parts::config()['maxDepth'] ?? 3);

        return $this->id === null ? FieldSettings::forNewField($this->builder, $depth) : FieldSettings::fromArray($this->builder, $depth);
    }

    /** The site's parts and the grid's presets for the settings form, or [null, []]. @return array{0: ?\BisonDigital\VariflowBuilder\Library\Parts\PartSet, 1: list<array<string, mixed>>} */
    private static function partsAndPresets(): array
    {
        try {
            $siteId = (int) Craft::$app->getSites()->getPrimarySite()->id;
            $pages = Plugin::getInstance()->pages;

            return [$pages->parts($siteId), array_values((array) ($pages->tokens($siteId)?->grid()['presets'] ?? []))];
        } catch (\Throwable) {
            return [null, []];
        }
    }

    private static function depth(): int
    {
        return (int) (\BisonDigital\VariflowBuilder\Craft\services\Parts::config()['maxDepth'] ?? 3);
    }

    protected function defineRules(): array
    {
        $rules = parent::defineRules();
        $rules[] = ['builder', function (string $attribute): void {
            [$set, $presets] = self::partsAndPresets();
            foreach (SettingsForm::problems($this->builder, $set, $presets, self::depth()) as $problem) {
                $this->addError($attribute, $problem);
            }
        }];

        return $rules;
    }

    public function beforeSave(bool $isNew): bool
    {
        // Craft calls this before validate(): refuse a post the form refuses while it's still a post.
        if (SettingsForm::isPost($this->builder)) {
            [$set, $presets] = self::partsAndPresets();
            $problems = SettingsForm::problems($this->builder, $set, $presets, self::depth());
            foreach ($problems as $problem) {
                $this->addError('builder', $problem);
            }
            if ($problems !== []) {
                return false;
            }
            $this->builder = SettingsForm::posted($this->builder, $set, $presets, self::depth());
        }
        $this->builder = $this->fieldSettings()->toArray();

        return parent::beforeSave($isNew);
    }

    /** EE's settings form (SettingsForm). A post shown again after a refused save keeps what was typed. */
    public function getSettingsHtml(): ?string
    {
        [$set, $presets] = self::partsAndPresets();
        $typed = SettingsForm::isPost($this->builder) ? $this->builder : null;
        $s = $typed !== null ? FieldSettings::fromArray(SettingsForm::posted($typed, $set, $presets, self::depth()), self::depth()) : $this->fieldSettings();
        $errors = '';
        foreach ($this->getErrors('builder') as $e) {
            $errors .= Html::tag('li', Html::encode($e));
        }

        return ($errors === '' ? '' : Html::tag('ul', $errors, ['class' => 'errors']))
            . SettingsForm::html($s, $set, $presets, $typed);
    }

    public function normalizeValue(mixed $value, ?ElementInterface $element): mixed
    {
        if ($value instanceof PageValue) {
            return $value;
        }
        $tree = PageTree::blank();
        $unreadable = null;
        try {
            if (is_array($value)) {
                $tree = PageTree::decode(Json::encode($value));
            } elseif (is_string($value) && trim($value) !== '') {
                $tree = PageTree::decode($value);
            }
        } catch (\InvalidArgumentException $e) {
            // Kept, so a save refuses it rather than storing an empty page over the old one (a
            // GraphQL mutation or a request with a broken tree).
            $unreadable = $e->getMessage();
            Plugin::getInstance()->pages::log(sprintf('Variflow Builder: field %s holds a tree that doesn\'t read: %s', $this->handle, $e->getMessage()));
        }

        return new PageValue($tree, $this, $element, $unreadable);
    }

    public function serializeValue(mixed $value, ?ElementInterface $element): mixed
    {
        return $value instanceof PageValue && ! $value->isEmpty() ? Json::decode(PageTree::encode($value->tree)) : null;
    }

    public function isValueEmpty(mixed $value, ElementInterface $element): bool
    {
        return ! $value instanceof PageValue || $value->isEmpty();
    }

    /**
     * <vfb-field>, as EE's publish form has it: a hidden input holding the tree (what Craft saves)
     * and one button that opens the page editor (the components bundle's <vfb-editor>). The
     * editor's endpoints get the field, the entry (or draft) and the site.
     */
    protected function inputHtml(mixed $value, ?ElementInterface $element, bool $inline): string
    {
        $tree = $value instanceof PageValue ? $value->tree : PageTree::blank();
        $siteId = (int) ($element?->siteId ?? Craft::$app->getSites()->getCurrentSite()->id);
        $plugin = Plugin::getInstance();
        try {
            $context = $plugin->editor->pageContext($plugin->pages->parts($siteId), $siteId);
        } catch (\Throwable $e) {
            return Html::tag('p', Html::encode($e->getMessage()), ['class' => 'error'])
                . Html::hiddenInput($this->handle, PageTree::sections($tree) === [] ? '' : PageTree::encode($tree));
        }
        if ($element === null || $element->id === null) {
            return Html::tag('p', 'Save the entry once to build its page.', ['class' => 'light'])
                . Html::hiddenInput($this->handle, PageTree::sections($tree) === [] ? '' : PageTree::encode($tree));
        }
        $url = static fn (string $what): string => \craft\helpers\UrlHelper::actionUrl('variflow-builder/editor/' . $what);
        $endpoints = ['data' => $url('data'), 'validate' => $url('validate'), 'insert' => $url('insert'), 'mostUsed' => $url('most-used'), 'render' => $url('render'), 'preview' => $url('preview'), 'savePattern' => $url('save-pattern'), 'entries' => $url('entries'), 'images' => $url('images'), 'upload' => $url('upload')];
        $ctx = [
            // The live canvas: the entry's preview target, loaded through editor/preview (services\Canvas).
            'preview' => ['mode' => 'craft'],
            'rte' => $context['rte'],
            'files' => (object) $context['files'],
            'uploads' => (object) $context['uploads'],
            'assets' => (bool) $context['assets'],
            'jsonEditor' => (bool) (Craft::$app->getConfig()->getConfigFromFile('variflow-builder')['jsonEditor'] ?? false),
            'member' => (int) Craft::$app->getUser()->getId(),
            'strings' => \BisonDigital\VariflowBuilder\Craft\services\Editor::strings(),
        ];
        $input = Html::hiddenInput($this->handle, PageTree::sections($tree) === [] ? '' : PageTree::encode($tree), ['data-vfb-tree' => true, 'id' => $this->getInputId()]);
        $button = Html::button('Edit the page', ['class' => 'btn submit', 'data-vfb-open' => true, 'disabled' => true])
            . ($context['bundle'] === null ? ' ' . Html::tag('span', 'The editor\'s scripts are missing: run tools/build.php after building the components.', ['class' => 'light']) : '');
        $count = count(PageTree::sections($tree));
        $summary = Html::tag('span', $count === 0 ? 'No sections yet.' : ($count === 1 ? '1 section.' : $count . ' sections.'), ['class' => 'light', 'data-vfb-summary' => true]);

        return Html::tag('vfb-field', $input . Html::tag('p', $button . ' ' . $summary, ['class' => 'vfb-field__launch']), [
            'class' => 'vfb-field',
            'data' => [
                'field-id' => (string) (int) $this->id,
                'field-name' => $this->handle,
                'field-label' => (string) $this->name,
                'entry-id' => (string) (int) $element->id,
                'site-id' => (string) $siteId,
                'platform' => 'craft',
                'endpoints' => $endpoints,
                'context' => $ctx,
            ],
        ]);
    }

    /** GraphQL: the page rendered, by section, or as its tree (gql\PageType). */
    public function getContentGqlType(): \GraphQL\Type\Definition\Type|array
    {
        return \BisonDigital\VariflowBuilder\Craft\gql\PageType::get();
    }

    public function getElementValidationRules(): array
    {
        return [['validatePage', 'skipOnEmpty' => false]];
    }

    /** EE's checks and save policy; problems the policy lets through are logged on the element. */
    public function validatePage(ElementInterface $element): void
    {
        $value = $element->getFieldValue($this->handle);
        if ($value instanceof PageValue && $value->unreadable !== null) {
            $element->addError("field:{$this->handle}", 'The page couldn\'t be read, so nothing was saved: ' . $value->unreadable);

            return;
        }
        $tree = $value instanceof PageValue ? $value->tree : PageTree::blank();
        if (PageTree::sections($tree) === []) {
            return;
        }
        try {
            $issues = Plugin::getInstance()->pages->validatePage($tree, $this->fieldSettings(), $this->previous($element), (int) $element->siteId);
        } catch (\Throwable $e) {
            $element->addError("field:{$this->handle}", $e->getMessage());

            return;
        }
        if ($issues === []) {
            return;
        }
        // Live: a saved entry that's enabled, or a draft being applied (a new entry's first save is
        // its fresh draft applied). Craft validates those in the live scenario; autosaved drafts aren't.
        $enabled = $element->enabled && $element->getEnabledForSite();
        $live = $enabled && (! ElementHelper::isDraftOrRevision($element) || $element->getScenario() === \craft\base\Element::SCENARIO_LIVE);
        $decision = SavePolicy::decide($issues, SavePolicy::mode($this->fieldSettings(), Craft::$app->getConfig()->getConfigFromFile('variflow-builder')['saveWithProblems'] ?? null), $live ? 'open' : 'closed');
        foreach (array_slice($decision['refuse'], 0, 20) as $issue) {
            $element->addError("field:{$this->handle}", $issue->message);
        }
    }

    public function afterElementSave(ElementInterface $element, bool $isNew): void
    {
        parent::afterElementSave($element, $isNew);
        if (ElementHelper::isDraftOrRevision($element) || $element->id === null) {
            return;
        }
        $value = $element->getFieldValue($this->handle);
        Plugin::getInstance()->pages->recordUsage((int) $element->siteId, (int) $element->id, (int) $this->id, (string) ($element->title ?? ''), $value instanceof PageValue ? $value->tree : PageTree::blank());
    }

    protected function searchKeywords(mixed $value, ElementInterface $element): string
    {
        if (! $value instanceof PageValue || $value->isEmpty()) {
            return '';
        }
        $words = [];
        foreach (PageTree::walk($value->tree) as $item) {
            foreach ((array) ($item['node']['fields'] ?? []) as $v) {
                if (is_string($v)) {
                    $words[] = strip_tags($v);
                }
            }
        }

        return implode(' ', $words);
    }

    /** What the canonical entry holds before this save (null for a new one). @return array<string, mixed>|null */
    private function previous(ElementInterface $element): ?array
    {
        $id = $element->getCanonicalId();
        if ($id === null) {
            return null;
        }
        $stored = $element::find()->id($id)->siteId($element->siteId)->status(null)->one();
        $value = $stored?->getFieldValue($this->handle);

        return $value instanceof PageValue && ! $value->isEmpty() ? $value->tree : null;
    }
}
