<?php

namespace BisonDigital\VariflowBuilder\Craft\controllers;

use BisonDigital\VariflowBuilder\Craft\Plugin;
use BisonDigital\VariflowBuilder\Library\Page\PageTree;
use craft\web\Controller;
use yii\web\Response;

/**
 * The page editor's endpoints, as EE's (ControlPanel/Routes/Editor.php): POST from the CP (Craft
 * checks the CSRF token, sent as the X-CSRF-Token header), the request as JSON in a `payload`
 * field with field_id, entry_id (the entry or draft being edited) and site_id:
 *
 *   actions/variflow-builder/editor/data
 *   actions/variflow-builder/editor/validate     … + tree
 *   actions/variflow-builder/editor/insert       … + tree, kind (section|component|layout|pattern), name
 *   actions/variflow-builder/editor/most-used
 *   actions/variflow-builder/editor/render       … + tree, ids (section ids)
 *   actions/variflow-builder/editor/save-pattern … + tree, ids, label, name, description, icon, lock, editable, check
 *   actions/variflow-builder/editor/preview      … + tree, bridge (the editor's bridge token) → {url}
 *   actions/variflow-builder/editor/entries      … + part, field, and ids or q, channel, page
 *   actions/variflow-builder/editor/images       … + values, assets
 *   actions/variflow-builder/editor/upload       … + directories, dir (a volume ID), and the file
 *
 * Each checks the user may save that entry and that the field is a Builder field in its layout
 * (Editor::target). Refusals are JSON {error} with a 4xx status.
 */
class EditorController extends Controller
{
    protected array|int|bool $allowAnonymous = false;

    public function beforeAction($action): bool
    {
        $this->requireCpRequest();
        $this->requirePostRequest();

        return parent::beforeAction($action);
    }

    public function actionData(): Response
    {
        return $this->run_(fn (array $t, array $p) => $this->editor()->data($t['field'], $t['entry'], $t['siteId']));
    }

    public function actionValidate(): Response
    {
        return $this->run_(fn (array $t, array $p) => $this->editor()->validateTree($t['field'], $t['entry'], $t['siteId'], self::tree($p)));
    }

    public function actionInsert(): Response
    {
        return $this->run_(fn (array $t, array $p) => $this->editor()->insert($t['field'], $t['siteId'], self::tree($p), (string) ($p['kind'] ?? ''), (string) ($p['name'] ?? '')));
    }

    public function actionMostUsed(): Response
    {
        return $this->run_(fn (array $t, array $p) => ['patterns' => $this->editor()->mostUsed($t['field'], $t['entry'])]);
    }

    public function actionRender(): Response
    {
        return $this->run_(function (array $t, array $p): array {
            $ids = $p['ids'] ?? [];
            if (! is_array($ids) || array_filter($ids, static fn ($v) => ! is_string($v)) !== []) {
                throw new \InvalidArgumentException('ids is a list of section ids.');
            }
            $out = $this->editor()->render($t['field'], $t['entry'], $t['siteId'], self::tree($p), array_values($ids));
            $this->response->getHeaders()->set('Server-Timing', 'render;dur=' . $out['ms']);

            return $out;
        });
    }

    public function actionSavePattern(): Response
    {
        if (! \BisonDigital\VariflowBuilder\Craft\services\Patterns::can()) {
            return $this->fail('You can\'t save patterns: you need the "Save patterns" permission (Users › User groups › Variflow Builder).', 403);
        }

        return $this->run_(fn (array $t, array $p) => $this->editor()->savePattern($t['field'], $t['siteId'], self::tree($p), $p));
    }

    public function actionPreview(): Response
    {
        return $this->run_(fn (array $t, array $p) => $this->editor()->canvas($t['field'], $t['entry'], $t['siteId'], self::tree($p), $p['bridge'] ?? null));
    }

    public function actionEntries(): Response
    {
        return $this->run_(fn (array $t, array $p) => $this->editor()->entries($t['siteId'], $p));
    }

    public function actionImages(): Response
    {
        return $this->run_(fn (array $t, array $p) => $this->editor()->images($t['siteId'], $p));
    }

    public function actionUpload(): Response
    {
        return $this->run_(fn (array $t, array $p) => $this->editor()->upload($t['siteId'], $p));
    }

    private function editor(): \BisonDigital\VariflowBuilder\Craft\services\Editor
    {
        return Plugin::getInstance()->editor;
    }

    /** @param \Closure(array{field: mixed, entry: mixed, siteId: int}, array<string, mixed>): array<string, mixed> $work */
    private function run_(\Closure $work): Response
    {
        $payload = json_decode((string) $this->request->getBodyParam('payload', ''), true);
        if (! is_array($payload)) {
            return $this->fail('The request needs a JSON "payload".', 400);
        }
        // The Thumbnail control (Builder › Patterns › Edit, Builder › Parts › Edit): only images and
        // upload, for users who may edit there; the site is the payload's.
        $thumbnail = is_string($payload['thumbnail'] ?? null) ? $payload['thumbnail'] : null;
        if ($thumbnail !== null) {
            $refusal = self::thumbnailRefusal($thumbnail);
            if ($refusal !== null) {
                return $this->fail($refusal, 403);
            }
            if (! in_array($this->action->id, ['images', 'upload'], true)) {
                return $this->fail('The Thumbnail control only finds and uploads images.', 404);
            }
            $siteId = (int) ($payload['site_id'] ?? 0);
            if (! \BisonDigital\VariflowBuilder\Craft\services\Patterns::siteAccess($siteId)) {
                return $this->fail('There\'s no site ' . $siteId . ' you can edit.', 403);
            }

            return $this->answer($work, ['field' => null, 'entry' => null, 'siteId' => $siteId], $payload);
        }
        try {
            // Builder › Patterns › Edit tree: a saved pattern, not a field's page (only data,
            // validate, insert, render, images and upload answer).
            $patternId = (int) ($payload['pattern_id'] ?? 0);
            if ($patternId > 0 && ! in_array($this->action->id, ['data', 'validate', 'insert', 'render', 'images', 'upload', 'entries'], true)) {
                return $this->fail('That isn\'t available while editing a pattern\'s tree.', 403);
            }
            $target = $patternId > 0
                ? $this->editor()->patternTarget($patternId)
                : $this->editor()->target((int) ($payload['field_id'] ?? 0), (int) ($payload['entry_id'] ?? 0), (int) ($payload['site_id'] ?? 0));
        } catch (\DomainException $e) {
            return $this->fail($e->getMessage(), 403);
        }
        return $this->answer($work, $target, $payload);
    }

    private function answer(\Closure $work, array $target, array $payload): Response
    {
        try {
            $out = $work($target, $payload);
        } catch (\InvalidArgumentException $e) {
            return $this->fail($e->getMessage(), 422);
        }
        $this->response->getHeaders()->set('Cache-Control', 'no-store');

        return $this->asJson($out);
    }

    /** Why the user may not use the Thumbnail control for $what ("pattern" or "part"), or null. */
    private static function thumbnailRefusal(string $what): ?string
    {
        if ($what === 'pattern') {
            return \BisonDigital\VariflowBuilder\Craft\services\Patterns::can() ? null : 'You can\'t change saved patterns: you need the "Save patterns" permission.';
        }
        if ($what === 'part') {
            return \BisonDigital\VariflowBuilder\Craft\services\PartEditor::refusal('edit');
        }

        return 'Set a thumbnail from Builder › Parts or Builder › Saved patterns.';
    }

    private function fail(string $message, int $status): Response
    {
        $this->response->setStatusCode($status);

        return $this->asJson(['error' => $message]);
    }

    /** @return array<string, mixed> */
    private static function tree(array $payload): array
    {
        $tree = $payload['tree'] ?? null;
        if (is_string($tree)) {
            return PageTree::decode($tree);
        }
        if ($tree === null || $tree === []) {
            return PageTree::blank();
        }
        if (! is_array($tree)) {
            throw new \InvalidArgumentException('tree is the page: {"v": 1, "sections": [ … ]}.');
        }

        return PageTree::decode((string) json_encode($tree));
    }
}
