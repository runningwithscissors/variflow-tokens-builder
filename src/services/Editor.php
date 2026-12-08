<?php

namespace BisonDigital\VariflowBuilder\Craft\services;

use BisonDigital\VariflowBuilder\Craft\content\CraftContentLookup;
use BisonDigital\VariflowBuilder\Craft\editor\CraftEditorImages;
use BisonDigital\VariflowBuilder\Craft\editor\CraftEntryCatalog;
use BisonDigital\VariflowBuilder\Craft\editor\CraftThumbnails;
use BisonDigital\VariflowBuilder\Craft\fields\BuilderField;
use BisonDigital\VariflowBuilder\Craft\fields\PageValue;
use BisonDigital\VariflowBuilder\Craft\Plugin;
use BisonDigital\VariflowBuilder\Craft\web\EditorAsset;
use BisonDigital\VariflowBuilder\Library\Editor\DesignPickers;
use BisonDigital\VariflowBuilder\Library\Editor\EditorData;
use BisonDigital\VariflowBuilder\Library\Editor\EntryPicker;
use BisonDigital\VariflowBuilder\Library\Editor\Inserter;
use BisonDigital\VariflowBuilder\Library\Editor\IntegrationEnvironment;
use BisonDigital\VariflowBuilder\Library\Editor\IssueMap;
use BisonDigital\VariflowBuilder\Library\Editor\MostUsed;
use BisonDigital\VariflowBuilder\Library\Editor\SectionRenders;
use BisonDigital\VariflowBuilder\Library\Page\FieldSettings;
use BisonDigital\VariflowBuilder\Library\Page\Fixes;
use BisonDigital\VariflowBuilder\Library\Page\Restrictions;
use BisonDigital\VariflowBuilder\Library\Parts\Issue;
use BisonDigital\VariflowBuilder\Library\Patterns\Copies;
use BisonDigital\VariflowBuilder\Library\Patterns\PatternSaver;
use BisonDigital\VariflowBuilder\Library\Patterns\SavedPattern;
use BisonDigital\VariflowBuilder\Library\Page\Ids;
use BisonDigital\VariflowBuilder\Library\Page\LicencePolicy;
use BisonDigital\VariflowBuilder\Library\Page\MotionCheck;
use BisonDigital\VariflowBuilder\Library\Page\PageTree;
use BisonDigital\VariflowBuilder\Library\Page\PageValidator;
use BisonDigital\VariflowBuilder\Library\Page\SavePolicy;
use BisonDigital\VariflowBuilder\Library\Parts\PartSet;
use BisonDigital\VariflowBuilder\Library\Parts\Thumbnails;
use Craft;
use craft\base\Component;
use craft\elements\Category;
use craft\elements\Entry;
use craft\helpers\ElementHelper;

/**
 * The page editor's server side on Craft ($plugin->editor), as EE's Service\Editor: the
 * endpoints' work for one Builder field of one entry (a draft or the entry itself) on one site,
 * after target() has checked the user may save that entry. It never saves the entry: Craft's
 * entry form does.
 *
 *   data      the editor data (EditorData)
 *   validate  a tree → issues by node id, against what the canonical entry holds now
 *   insert    a part or pattern → new nodes with ids that are new on the posted tree
 *   most-used the field's section patterns, most used across the section first
 *   render    sections of a tree → their HTML as the page previews them (the live canvas, BC4)
 *   savePattern  the selection → a saved pattern (Patterns::can() only)
 *   canvas    the tree kept for the canvas's preview request → the URL its frame loads (Canvas)
 *   entries   an entries field's search panel and picked rows (EntryPicker)
 *   images    stored image values described, and Variflow's assets
 *   upload    a dropped file into one of the field's volumes
 *
 * With a saved pattern (patternTarget(): Builder › Patterns › Edit tree) the same endpoints edit
 * its tree: no field and no entry, every shell and pattern allowed, Plan only, no stored page.
 */
class Editor extends Component
{
    /** Editing a saved pattern's tree (patternTarget()), not a field's page. */
    private ?SavedPattern $pattern = null;

    /**
     * The saved pattern a request edits (Edit tree), or why it may not.
     *
     * @return array{field: null, entry: null, siteId: int, pattern: SavedPattern}
     *
     * @throws \DomainException
     */
    public function patternTarget(int $patternId): array
    {
        if (! Patterns::can()) {
            throw new \DomainException('You can\'t change saved patterns: you need the "Save patterns" permission.');
        }
        $p = Plugin::getInstance()->patterns->store()->get($patternId);
        if ($p === null || Craft::$app->getSites()->getSiteById($p->siteId) === null) {
            throw new \DomainException('There\'s no saved pattern ' . $patternId . '.');
        }
        if (! Patterns::siteAccess($p->siteId)) {
            throw new \DomainException('You can\'t edit that site.');
        }
        $this->pattern = $p;

        return ['field' => null, 'entry' => null, 'siteId' => $p->siteId, 'pattern' => $p];
    }

    /** The rules the tree is held to: the field's, or (Edit tree) every part open. */
    public function settings(?BuilderField $field): FieldSettings
    {
        if ($this->pattern !== null || $field === null) {
            return new FieldSettings(openSections: true, maxDepth: Plugin::getInstance()->parts->loader()->maxDepth(), allowDetach: true);
        }

        return $field->fieldSettings();
    }
    /**
     * The field and entry a request edits, or why it may not.
     *
     * @return array{field: BuilderField, entry: Entry, siteId: int}
     *
     * @throws \DomainException a sentence for the editor (a 403)
     */
    public function target(int $fieldId, int $entryId, int $siteId): array
    {
        $site = Craft::$app->getSites()->getSiteById($siteId) ?? throw new \DomainException('There\'s no site ' . $siteId . '.');
        $entry = $entryId < 1 ? null : Entry::find()->id($entryId)->siteId($site->id)->status(null)->drafts(null)->provisionalDrafts(null)->one();
        if ($entry === null) {
            throw new \DomainException('There\'s no entry ' . $entryId . ' on that site.');
        }
        $field = null;
        foreach ($entry->getFieldLayout()?->getCustomFields() ?? [] as $f) {
            if ((int) $f->id === $fieldId && $f instanceof BuilderField) {
                $field = $f;
            }
        }
        if ($field === null) {
            throw new \DomainException('That entry has no Builder field ' . $fieldId . '.');
        }
        if (! Craft::$app->getElements()->canSave($entry)) {
            throw new \DomainException('You can\'t edit that entry.');
        }

        return ['field' => $field, 'entry' => $entry, 'siteId' => (int) $site->id];
    }

    /** @return array<string, mixed> */
    public function data(?BuilderField $field, ?Entry $entry, int $siteId): array
    {
        $pages = Plugin::getInstance()->pages;
        $set = $pages->parts($siteId);
        $settings = $this->settings($field);
        $data = (new EditorData($set, $settings, $pages->tokens($siteId), $this->environment($siteId), new Thumbnails(new CraftThumbnails($siteId))))->build(self::strings());
        $data['licence'] = ['state' => LicencePolicy::LICENSED, 'days' => 0, 'locked' => false, 'notice' => '', 'banner' => '', 'cookie' => 'variflow_builder_licence_hidden'];
        if ($this->pattern !== null || $field === null || $entry === null) {
            // Editing a saved pattern's tree: Plan only, and no saving patterns from inside it.
            $data['mostUsed'] = [];
            $data['preview'] = ['source' => null, 'uri' => null, 'reason' => 'pattern', 'settings' => ''];
            $data['canSavePatterns'] = false;
            if ($this->pattern !== null) {
                $data['editingPattern'] = ['id' => $this->pattern->id, 'name' => $this->pattern->name, 'label' => $this->pattern->label, 'root' => $this->pattern->root];
            }

            return $data;
        }
        $data['mostUsed'] = $this->mostUsed($field, $entry, $set);
        $config = Craft::$app->getConfig()->getConfigFromFile('variflow-builder')['saveWithProblems'] ?? null;
        $data['settings']['problems'] = SavePolicy::mode($settings, $config);
        $data['settings']['problemsForced'] = $config === 'y' || $config === true;
        $canonical = $entry->getCanonical(true);
        $data['entryStatus'] = $canonical->enabled && $canonical->getEnabledForSite() && ! ElementHelper::isDraft($canonical) ? 'open' : 'closed';
        // The live canvas (BC4): the entry's preview target, or why there's none (Canvas).
        $data['preview'] = Canvas::info($entry);
        $data['canSavePatterns'] = Patterns::can();

        return $data;
    }

    /** @return array{issues: object, count: int, advice: mixed} */
    public function validateTree(?BuilderField $field, ?Entry $entry, int $siteId, array $tree): array
    {
        $tree = Ids::assign($tree);
        $pages = Plugin::getInstance()->pages;
        $settings = $this->settings($field);
        $issues = $pages->validatePage($tree, $settings, $this->stored($field, $entry), $siteId);
        $fixes = new Fixes($pages->parts($siteId), $settings, $pages->tokens($siteId)?->grid(), new CraftContentLookup($siteId));
        // Motion advice, and empty columns (blank space, with their fix): never a refusal.
        $advice = [
            ...MotionCheck::advice($tree, $pages->parts($siteId), $pages->tokens($siteId)),
            ...(new PageValidator($pages->parts($siteId), $settings))->emptyColumnAdvice($tree, $fixes),
        ];

        return ['issues' => (object) IssueMap::byNode($tree, $issues, $fixes), 'count' => count($issues), 'advice' => $advice];
    }

    /** @return array{nodes: list<array<string, mixed>>, root: string} */
    public function insert(?BuilderField $field, int $siteId, array $tree, string $kind, string $name): array
    {
        $pages = Plugin::getInstance()->pages;
        $grid = $pages->tokens($siteId)?->grid();

        return (new Inserter($pages->parts($siteId), (array) ($grid['presets'] ?? [])))->insert($tree, $kind, $name, $this->settings($field));
    }

    /**
     * Sections of the editor's unsaved tree, rendered as the entry's page previews them. A section
     * that breaks its lock isn't rendered (SectionRenders).
     *
     * @param list<string> $ids
     * @return array{sections: object, ms: float}
     */
    public function render(?BuilderField $field, ?Entry $entry, int $siteId, array $tree, array $ids): array
    {
        $start = microtime(true);
        $pages = Plugin::getInstance()->pages;
        $settings = $this->settings($field);
        $tree = Ids::assign($tree);
        $validator = new PageValidator($pages->parts($siteId), $settings, $pages->tokens($siteId), new CraftContentLookup($siteId), $pages::licence());
        $renderer = $pages->renderer($siteId, true, 'the editor\'s canvas', $settings->maxDepth);
        $sections = (new SectionRenders($validator, static fn (array $t, array $wanted): array => $renderer->renderSections($t, $wanted)))->render($tree, $this->stored($field, $entry), $ids);

        return ['sections' => (object) $sections, 'ms' => round((microtime(true) - $start) * 1000, 1)];
    }

    /**
     * Save as pattern (EE's Editor::savePattern): the selection ({ids}) as a new saved pattern
     * ({label, name, description, icon, lock, editable}); {check: true} only checks it. The
     * answer: {ok, name, root, tree, controls, issues} and, once saved, the editor's {pattern}
     * entry and {replacement} (the selection, now linked copies).
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function savePattern(BuilderField $field, int $siteId, array $tree, array $payload): array
    {
        $tree = Ids::assign($tree);
        $selection = PatternSaver::fromSelection($tree, array_values(array_filter((array) ($payload['ids'] ?? []), 'is_string')));
        $settings = $field->fieldSettings();
        if (Restrictions::inTree($settings, $selection['root'], $selection['tree']) !== []) {
            throw new \InvalidArgumentException('The selection holds a part this field doesn\'t allow, so it can\'t be saved as a pattern here.');
        }
        $draft = PatternSaver::draft($payload, $siteId, $selection['root'], $selection['tree'], null, Patterns::member(), time());
        $patterns = Plugin::getInstance()->patterns;
        $check = ! empty($payload['check']);
        $result = $patterns->save($draft, ! $check);
        $out = [
            'ok' => $result['ok'],
            'name' => $draft->name,
            'root' => $selection['root'],
            'tree' => $selection['tree'],
            'controls' => $patterns->saver($siteId)->controls($selection['tree']),
            'issues' => array_map(static fn (Issue $i) => ['message' => $i->message, 'code' => $i->code, 'pointer' => $i->pointer, 'severity' => $i->severity], $result['issues']),
        ];
        if ($check || ! $result['ok'] || $result['pattern'] === null) {
            return $out;
        }
        $out['pattern'] = $patterns->entry($siteId, $result['pattern'], $settings);
        $out['replacement'] = Copies::link($selection['nodes'], $result['pattern']);

        return $out;
    }

    /**
     * The canvas's page: keep the editor's tree for its preview request and answer with the URL
     * (Canvas::stash).
     *
     * @return array{url: string}
     */
    public function canvas(BuilderField $field, Entry $entry, int $siteId, array $tree, mixed $bridge): array
    {
        return Canvas::stash($field, $entry, $siteId, Ids::assign($tree), $bridge);
    }

    /**
     * The entry picker for one entries field of one component (the payload's `part` and `field`):
     * `ids` resolves picks to rows; otherwise a search (`q`, `channel`, `page`).
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function entries(int $siteId, array $payload): array
    {
        $set = Plugin::getInstance()->pages->parts($siteId);
        $part = $set->component((string) ($payload['part'] ?? ''));
        $f = $part?->field((string) ($payload['field'] ?? ''));
        if ($f === null || $f->type !== 'entries') {
            throw new \InvalidArgumentException('That isn\'t an entries field of a component on this site.');
        }
        $picker = new EntryPicker(new CraftEntryCatalog(), $siteId, CraftEntryCatalog::access($siteId), self::sectionLabel(...));
        if (array_key_exists('ids', $payload)) {
            if (! is_array($payload['ids'])) {
                throw new \InvalidArgumentException('ids is a list of entry IDs.');
            }

            return $picker->resolve($f, array_values($payload['ids']));
        }
        $channel = $payload['channel'] ?? null;

        return $picker->search($f, is_string($payload['q'] ?? null) ? $payload['q'] : '', is_string($channel) ? $channel : null, (int) ($payload['page'] ?? 1));
    }

    /** @return array<string, mixed> */
    public function images(int $siteId, array $payload): array
    {
        $images = new CraftEditorImages($siteId);
        $out = ['images' => $images->describe(array_values(array_filter((array) ($payload['values'] ?? []), static fn ($v) => is_int($v) || is_string($v))))];
        if (($payload['assets'] ?? false) === true) {
            $out['assets'] = $images->assets();
        }

        return $out;
    }

    /** @return array<string, mixed> */
    public function upload(int $siteId, array $payload): array
    {
        return (new CraftEditorImages($siteId))->upload((string) ($payload['directories'] ?? 'all'), (int) ($payload['dir'] ?? 0));
    }

    /** @return list<array{name: string, count: int}> */
    public function mostUsed(?BuilderField $field, ?Entry $entry, ?PartSet $set = null): array
    {
        if ($field === null || $entry === null) {
            return [];
        }
        $siteId = (int) $entry->siteId;
        $set ??= Plugin::getInstance()->pages->parts($siteId);
        $values = [];
        $section = $entry->getSection();
        if ($section !== null) {
            foreach (Entry::find()->sectionId($section->id)->siteId($siteId)->status(null)->limit(500)->all() as $other) {
                $value = $other->getFieldValue($field->handle);
                if ($value instanceof PageValue && ! $value->isEmpty()) {
                    $values[] = PageTree::encode($value->tree);
                }
            }
        }

        return MostUsed::patterns($set, $field->fieldSettings(), $values);
    }

    /**
     * What the publish form adds for the editor, once per page: the editor bundle, Tokens' picker
     * script, and Craft's CKEditor when it's installed. Returns the field's context for the client:
     * how rich text is edited, the asset modal's sources and the upload volumes by an image
     * field's directories, whether Variflow's assets exist.
     *
     * @return array<string, mixed>
     */
    public function pageContext(PartSet $set, int $siteId): array
    {
        static $context = null;
        if ($context !== null) {
            return $context;
        }
        $view = Craft::$app->getView();
        $context = ['rte' => null, 'files' => [], 'uploads' => [], 'assets' => false, 'bundle' => EditorAsset::entry()];
        if ($context['bundle'] !== null) {
            $view->registerJsFile($context['bundle'], ['type' => 'module']);
        }
        try {
            foreach ((array) (Gate::service()?->assets()['scripts'] ?? []) as $url) {
                $view->registerJsFile((string) $url, ['type' => 'module']);
            }
        } catch (\Throwable) {
        }
        if (Gate::mode($siteId) === Gate::MODE_DESIGN && ($picker = EditorAsset::picker()) !== null) {
            // S3: no Tokens, so Builder's own <vf-picker> for the design file's pickers.
            $view->registerJsFile($picker, ['type' => 'module']);
        }
        $needsRte = false;
        $dirs = [];
        foreach ($set->parts as $part) {
            foreach ($part->fields as $f) {
                $needsRte = $needsRte || $f->type === 'richtext';
                if ($f->type === 'image') {
                    // Keyed as the editor's client keys it: a list is String(list), "a,b".
                    $d = $f->options['directories'] ?? 'all';
                    $dirs[is_array($d) ? implode(',', array_map('strval', $d)) : (is_scalar($d) ? (string) $d : 'all')] = true;
                }
            }
        }
        if ($needsRte && class_exists(\craft\ckeditor\web\assets\ckeditor\CkeditorAsset::class) && Craft::$app->getPlugins()->isPluginEnabled('ckeditor')) {
            $view->registerAssetBundle(\craft\ckeditor\web\assets\ckeditor\CkeditorAsset::class);
            $context['rte'] = ['kind' => 'craft-ckeditor'];
        }
        $images = new CraftEditorImages($siteId);
        foreach (array_keys($dirs) as $d) {
            $context['files'][$d] = ['kind' => 'craft-assets', 'sources' => CraftEditorImages::sources((string) $d)];
            $context['uploads'][$d] = $images->uploadDirs((string) $d);
        }
        $context['assets'] = $dirs !== [] && $images->assets() !== [];

        return $context;
    }

    /** One of EE's language strings ("variflow_builder_none"), for copy Builder shares with EE; the key when it's missing. */
    public static function lang(string $key): string
    {
        return (string) (self::language()[$key] ?? $key);
    }

    /** EE's language file, as bundled (lib/builder-lang.php). @return array<string, string> */
    public static function language(): array
    {
        static $lang = null;
        if ($lang !== null) {
            return $lang;
        }
        $file = dirname(__DIR__, 2) . '/lib/builder-lang.php';

        return $lang = is_file($file) ? (static function (string $file): array {
            $lang = [];
            include $file;

            return is_array($lang) ? $lang : [];
        })($file) : [];
    }

    /** The editor's copy: EE's variflow_builder_ed_* strings without the prefix, with Craft's words where EE's differ. @return array<string, string> */
    public static function strings(): array
    {
        static $out = null;
        if ($out !== null) {
            return $out;
        }
        $out = [];
        foreach (self::language() as $key => $value) {
            if (is_string($key) && str_starts_with($key, 'variflow_builder_ed_')) {
                $out[substr($key, 20)] = (string) $value;
            }
        }

        return $out = array_merge($out, require dirname(__DIR__) . '/editor-strings.php');
    }

    /** What the canonical entry holds now, ids assigned (null for an entry that's never been saved). @return array<string, mixed>|null */
    private function stored(?BuilderField $field, ?Entry $entry): ?array
    {
        if ($field === null || $entry === null) {
            return null;
        }
        $canonical = $entry->getIsCanonical() ? $entry : $entry->getCanonical(true);
        if (ElementHelper::isDraft($canonical) || $canonical->id === null) {
            return null;
        }
        $fresh = Entry::find()->id($canonical->id)->siteId($entry->siteId)->status(null)->one();
        $value = $fresh?->getFieldValue($field->handle);

        return $value instanceof PageValue && ! $value->isEmpty() ? Ids::assign($value->tree) : null;
    }

    private function environment(int $siteId): IntegrationEnvironment
    {
        return new IntegrationEnvironment(
            Gate::service(),
            $siteId,
            static function (int|string $group) use ($siteId): array {
                $categories = Craft::$app->getCategories();
                $g = is_int($group) || ctype_digit((string) $group) ? $categories->getGroupById((int) $group) : ($categories->getGroupByHandle((string) $group) ?? self::groupByName((string) $group));
                if ($g === null) {
                    return [];
                }
                $out = [];
                foreach (Category::find()->groupId($g->id)->siteId($siteId)->status(null)->all() as $c) {
                    $out[] = ['value' => (string) $c->slug, 'label' => (string) $c->title];
                }

                return $out;
            },
            self::sectionLabel(...),
            design: Gate::mode($siteId) === Gate::MODE_DESIGN ? new DesignPickers(Gate::design($siteId)->design) : null,
        );
    }

    private static function groupByName(string $name): ?\craft\models\CategoryGroup
    {
        foreach (Craft::$app->getCategories()->getAllGroups() as $g) {
            if ($g->name === $name) {
                return $g;
            }
        }

        return null;
    }

    /** A section's name ("Journal") by its handle; the handle when there's none. */
    public static function sectionLabel(string $handle): string
    {
        return (string) (Craft::$app->getEntries()->getSectionByHandle($handle)?->name ?? $handle);
    }
}
