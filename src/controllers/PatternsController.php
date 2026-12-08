<?php

namespace BisonDigital\VariflowBuilder\Craft\controllers;

use BisonDigital\VariflowBuilder\Craft\Plugin;
use BisonDigital\VariflowBuilder\Craft\services\Patterns;
use BisonDigital\VariflowBuilder\Craft\services\ThumbnailControl;
use BisonDigital\VariflowBuilder\Library\Parts\Issue;
use BisonDigital\VariflowBuilder\Library\Page\PageTree;
use BisonDigital\VariflowBuilder\Library\Parts\Pattern;
use BisonDigital\VariflowBuilder\Library\Patterns\PatternPage;
use BisonDigital\VariflowBuilder\Library\Patterns\PatternIcons;
use BisonDigital\VariflowBuilder\Library\Patterns\SavedPattern;
use Craft;
use craft\helpers\Cp;
use craft\helpers\UrlHelper;
use craft\web\Controller;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;
use yii\web\Response;

/**
 * Builder › Patterns (EE's ControlPanel/Routes/Patterns.php): the site's saved patterns with where
 * they're used, Edit (label, name while unused, description, icon, lock, editable options) and
 * Delete. Who may: admins, and users with "Save patterns" (Craft's user permissions take the
 * place of EE's roles panel). Saved patterns are per site: Craft's site menu picks it.
 */
class PatternsController extends Controller
{
    public function beforeAction($action): bool
    {
        $this->requireCpRequest();
        $this->requirePermission('accessPlugin-variflow-builder');
        if (! Patterns::can()) {
            throw new ForbiddenHttpException('You can\'t save or manage patterns: you need the "Save patterns" permission (Users › User groups › Variflow Builder).');
        }

        return parent::beforeAction($action);
    }

    public function actionIndex(): Response
    {
        $site = Cp::requestedSite() ?? Craft::$app->getSites()->getPrimarySite();
        $siteId = (int) $site->id;
        $service = Plugin::getInstance()->patterns;
        $saved = $service->store()->all($siteId);
        $versions = [];
        foreach ($saved as $p) {
            $versions[$p->name] = $p->version;
        }
        $usage = $service->usage($siteId, $versions);
        $files = [];
        foreach (Plugin::getInstance()->pages->parts($siteId)->patterns() as $p) {
            if ($p->source === Pattern::SOURCE_FILE) {
                $files[$p->name] = $p->file;
            }
        }
        $names = Patterns::names(array_merge(array_map(static fn ($p) => $p->createdBy, $saved), array_map(static fn ($p) => $p->updatedBy, $saved)));
        $rows = [];
        foreach ($saved as $p) {
            $rows[] = [
                'p' => $p,
                'usage' => $usage[$p->name] ?? ['copies' => 0, 'pages' => 0, 'outdated' => 0],
                'shadowed' => $files[$p->name] ?? null,
                'created' => self::who($names, $p->createdBy, $p->createdAt),
                'updated' => $p->updatedAt > $p->createdAt ? self::who($names, $p->updatedBy, $p->updatedAt) : null,
                'edit' => UrlHelper::cpUrl('variflow-builder/patterns/' . $p->id),
                'tree' => UrlHelper::cpUrl('variflow-builder/patterns/' . $p->id . '/tree'),
                'delete' => UrlHelper::cpUrl('variflow-builder/patterns/' . $p->id . '/delete'),
            ];
        }

        return $this->renderTemplate('variflow-builder/patterns/index', [
            'title' => 'Saved patterns',
            'selectedSubnavItem' => 'patterns',
            'rows' => $rows,
            'site' => $site,
        ]);
    }

    public function actionEdit(?int $id = null): Response
    {
        [$p, $usage] = $this->find($id ?? (int) $this->request->getBodyParam('id'));
        $values = ['label' => $p->label, 'name' => $p->name, 'description' => $p->description, 'icon' => $p->icon ?? '', 'lock' => $p->lock, 'editable' => $p->editable, 'thumbnail' => $p->thumbnail];
        $errors = [];
        if ($this->request->getIsPost()) {
            $in = [
                'label' => trim((string) $this->request->getBodyParam('label', '')),
                'name' => $usage['copies'] > 0 ? $p->name : trim((string) $this->request->getBodyParam('name', '')),
                'description' => trim((string) $this->request->getBodyParam('description', '')),
                'icon' => trim((string) $this->request->getBodyParam('icon', '')),
                'lock' => (string) $this->request->getBodyParam('lock', $p->lock),
                'editable' => array_values(array_filter((array) $this->request->getBodyParam('editable', []), 'is_string')),
                'thumbnail' => $p->thumbnail,
            ];
            if ($this->request->getBodyParam('thumbnail_changed') === '1') {
                try {
                    $in['thumbnail'] = ThumbnailControl::posted($this->request->getBodyParam('thumbnail'));
                } catch (\InvalidArgumentException $e) {
                    $errors[] = $e->getMessage();
                }
            }
            $values = $in;
            $editable = $in['lock'] === Pattern::STRUCTURED ? $in['editable'] : [];
            $changedLock = $in['lock'] !== $p->lock || $editable !== $p->editable;
            $draft = $p->with([
                'label' => $in['label'],
                'name' => $in['name'],
                'description' => $in['description'],
                'icon' => $in['icon'] === '' ? null : $in['icon'],
                'lock' => $in['lock'],
                'editable' => $editable,
                'thumbnail' => $in['thumbnail'],
                // The lock is what copies are held to: a new one is a new version.
                'version' => $p->version + ($changedLock ? 1 : 0),
                'updatedBy' => Patterns::member(),
                'updatedAt' => time(),
            ]);
            $result = $errors === [] ? Plugin::getInstance()->patterns->save($draft) : ['ok' => false, 'issues' => []];
            if ($result['ok']) {
                Craft::$app->getSession()->setNotice(sprintf('Saved %s.', $draft->label));

                return $this->redirect($this->index($p));
            }
            $errors = array_merge($errors, array_values(array_map(static fn (Issue $i) => $i->message, array_filter($result['issues'], static fn (Issue $i) => $i->isError()))));
        }

        return $this->renderTemplate('variflow-builder/patterns/edit', [
            'title' => sprintf('Edit %s', $p->label),
            'selectedSubnavItem' => 'patterns',
            'crumbs' => [['label' => 'Saved patterns', 'url' => $this->index($p)]],
            'p' => $p,
            'values' => $values,
            'usage' => $usage,
            'errors' => $errors,
            'icons' => PatternIcons::NAMES,
            'controls' => Plugin::getInstance()->patterns->saver($p->siteId)->controls($p->tree),
            'thumb' => ThumbnailControl::options('pattern', $values['thumbnail'] ?? null, $p->siteId),
            'treeUrl' => UrlHelper::cpUrl('variflow-builder/patterns/' . $p->id . '/tree'),
        ]);
    }

    public function actionDelete(?int $id = null): Response
    {
        [$p, $usage] = $this->find($id ?? (int) $this->request->getBodyParam('id'));
        if ($this->request->getIsPost()) {
            Plugin::getInstance()->patterns->delete($p);
            Craft::$app->getSession()->setNotice(sprintf('Deleted %s.', $p->label));

            return $this->redirect($this->index($p));
        }

        return $this->renderTemplate('variflow-builder/patterns/delete', [
            'title' => sprintf('Delete %s?', $p->label),
            'selectedSubnavItem' => 'patterns',
            'crumbs' => [['label' => 'Saved patterns', 'url' => $this->index($p)]],
            'p' => $p,
            'usage' => $usage,
        ]);
    }

    /**
     * Edit tree (EE's Patterns::tree()): the page editor over the pattern's tree as a page
     * (PatternPage: a content pattern sits in one column of a holder section), and Save posts it
     * back. A changed tree is a new version.
     */
    public function actionTree(?int $id = null): Response
    {
        [$p] = $this->find($id ?? (int) $this->request->getBodyParam('id'));
        $plugin = Plugin::getInstance();
        $set = $plugin->pages->parts($p->siteId);
        $errors = [];
        $json = null;
        if ($this->request->getIsPost()) {
            $json = (string) $this->request->getBodyParam('tree', '');
            try {
                $tree = PatternPage::tree($p->root, PageTree::decode($json));
                $changed = json_encode($tree) !== json_encode($p->tree);
                $draft = $p->with(['tree' => $tree, 'version' => $p->version + ($changed ? 1 : 0), 'updatedBy' => Patterns::member(), 'updatedAt' => time()]);
                $result = $changed ? $plugin->patterns->save($draft) : ['ok' => true, 'issues' => []];
                if ($result['ok']) {
                    Craft::$app->getSession()->setNotice($changed ? sprintf('Saved the tree of %s: it\'s version %d now.', $p->label, $draft->version) : sprintf('The tree of %s hasn\'t changed.', $p->label));

                    return $this->redirect($this->index($p));
                }
                $errors = array_values(array_map(static fn (Issue $i) => $i->message, array_filter($result['issues'], static fn (Issue $i) => $i->isError())));
            } catch (\InvalidArgumentException $e) {
                $errors = [$e->getMessage()];
            }
        }
        try {
            $page = $json !== null && $json !== '' ? $json : PageTree::encode(PatternPage::page($p->root, $p->tree, $set));
        } catch (\InvalidArgumentException $e) {
            throw new \yii\web\BadRequestHttpException($e->getMessage());
        }
        $context = $plugin->editor->pageContext($set, $p->siteId);
        $url = static fn (string $what): string => UrlHelper::actionUrl('variflow-builder/editor/' . $what);

        return $this->renderTemplate('variflow-builder/patterns/tree', [
            'title' => sprintf('Edit the tree of %s', $p->label),
            'selectedSubnavItem' => 'patterns',
            'crumbs' => [['label' => 'Saved patterns', 'url' => $this->index($p)]],
            'p' => $p,
            'errors' => $errors,
            'tree' => $page,
            'bundle' => $context['bundle'],
            'endpoints' => ['data' => $url('data'), 'validate' => $url('validate'), 'insert' => $url('insert'), 'mostUsed' => $url('most-used'), 'render' => $url('render'), 'entries' => $url('entries'), 'images' => $url('images'), 'upload' => $url('upload')],
            'context' => [
                'rte' => $context['rte'],
                'files' => (object) $context['files'],
                'uploads' => (object) $context['uploads'],
                'assets' => (bool) $context['assets'],
                'jsonEditor' => (bool) (\BisonDigital\VariflowBuilder\Craft\services\Parts::config()['jsonEditor'] ?? false),
                'member' => Patterns::member(),
                'strings' => \BisonDigital\VariflowBuilder\Craft\services\Editor::strings(),
            ],
        ]);
    }

    /** @return array{0: SavedPattern, 1: array{copies: int, pages: int, outdated: int}} */
    private function find(int $id): array
    {
        $service = Plugin::getInstance()->patterns;
        $p = $service->store()->get($id);
        if ($p === null || Craft::$app->getSites()->getSiteById($p->siteId) === null) {
            throw new NotFoundHttpException('There\'s no saved pattern by that ID.');
        }
        if (! Patterns::siteAccess($p->siteId)) {
            throw new ForbiddenHttpException('You can\'t edit that site.');
        }

        return [$p, $service->usage($p->siteId)[$p->name] ?? ['copies' => 0, 'pages' => 0, 'outdated' => 0]];
    }

    private function index(SavedPattern $p): string
    {
        $site = Craft::$app->getSites()->getSiteById($p->siteId);

        return UrlHelper::cpUrl('variflow-builder/patterns', $site !== null ? ['site' => $site->handle] : []);
    }

    /** "Jon, Dec 2, 2026, 2:05 PM" @param array<int, string> $names */
    private static function who(array $names, int $member, int $time): string
    {
        $when = $time > 0 ? Craft::$app->getFormatter()->asDatetime($time, 'short') : '';

        return trim(($names[$member] ?? ($member > 0 ? '#' . $member : '')) . ($when !== '' ? ', ' . $when : ''), ', ');
    }
}
