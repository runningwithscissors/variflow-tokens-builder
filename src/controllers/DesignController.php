<?php

namespace BisonDigital\VariflowBuilder\Craft\controllers;

use BisonDigital\VariflowBuilder\Craft\Plugin;
use BisonDigital\VariflowBuilder\Craft\services\DesignEditor;
use BisonDigital\VariflowBuilder\Craft\services\Gate;
use BisonDigital\VariflowBuilder\Craft\services\Patterns;
use BisonDigital\VariflowBuilder\Craft\web\EditorAsset;
use BisonDigital\VariflowBuilder\Library\Edit\EditConflict;
use Craft;
use craft\helpers\UrlHelper;
use craft\web\Controller;
use yii\web\Response;

/**
 * S3b: Builder › Design (EE's ControlPanel/Routes/Design): templates/_sections/design.json as a
 * form (<vfb-design>, the same component as EE's), on a site without Variflow Tokens. The page
 * reads the file; the form posts the whole file back to the same URL (Craft checks the CSRF
 * header):
 *
 *   POST vfbAction=check   DesignCheck's answer as JSON: errors, warnings, pages using what's removed
 *   POST vfbAction=save    the same, and when nothing blocks the file is written (refused, 409, when
 *                       it changed since the page loaded: `expected` is its hash then)
 *   GET  rev=<id>       a revision's file, to load into the form (nothing is saved until Save)
 *
 * With Tokens, the page says the token build is the source. Without the right to edit parts
 * (cpEditing / allowAdminChanges, the "Edit parts" permission) it shows the file read-only.
 */
class DesignController extends Controller
{
    protected array|bool|int $allowAnonymous = false;

    public function beforeAction($action): bool
    {
        $this->requireCpRequest();
        $this->requirePermission('accessPlugin-variflow-builder');
        $this->requirePermission(Plugin::PERMISSION_PARTS);

        return parent::beforeAction($action);
    }

    public function actionIndex(): Response
    {
        $request = Craft::$app->getRequest();
        if (Gate::mode() !== Gate::MODE_DESIGN) {
            if ($request->getIsPost()) {
                return $this->answer(['error' => DesignEditor::string('tokens')], 403);
            }

            return $this->renderTemplate('variflow-builder/design', ['title' => 'Design', 'selectedSubnavItem' => 'design', 'tokens' => true, 'message' => DesignEditor::string('tokens')]);
        }
        $editor = new DesignEditor();
        $refusal = DesignEditor::refusal();
        if ($request->getIsPost()) {
            if ($refusal !== null) {
                return $this->answer(['error' => $refusal], 403);
            }
            $json = str_replace(["\r\n", "\r"], "\n", (string) $request->getBodyParam('design', ''));
            if ($request->getBodyParam('vfbAction') === 'save') {
                try {
                    $check = $editor->save($json, (string) $request->getBodyParam('expected', ''));
                } catch (EditConflict) {
                    return $this->answer(['error' => DesignEditor::string('conflict'), 'conflict' => true], 409);
                } catch (\RuntimeException $e) {
                    return $this->answer(['error' => $e->getMessage()], 500);
                }

                return $this->answer($check->toArray() + ['saved' => ! $check->blocks(), 'hash' => DesignEditor::hash($editor->read())]);
            }

            return $this->answer($editor->check($json)->toArray());
        }
        $rev = (int) $request->getQueryParam('rev', 0);
        if ($rev > 0) {
            $r = $editor->revision($rev);

            return $r === null ? $this->answer(['error' => DesignEditor::string('no_revision')], 404) : $this->answer(['design' => (string) $r->json]);
        }

        $current = $editor->read();
        $list = $editor->revisions();
        $names = Patterns::names(array_map(static fn ($r) => $r->memberId, $list));
        $formatter = Craft::$app->getFormatter();
        $revisions = [];
        foreach ($list as $r) {
            $revisions[] = [
                'id' => $r->id,
                'when' => $formatter->asDatetime($r->createdAt, 'short'),
                'who' => $r->memberId > 0 ? ($names[$r->memberId] ?? '#' . $r->memberId) : DesignEditor::string('on_disk'),
                'url' => UrlHelper::cpUrl('variflow-builder/design', ['rev' => $r->id]),
            ];
        }

        return $this->renderTemplate('variflow-builder/design', [
            'title' => 'Design',
            'selectedSubnavItem' => 'design',
            'tokens' => false,
            'bundle' => EditorAsset::entry(),
            'loading' => DesignEditor::string('loading'),
            'config' => [
                'design' => $current ?? '',
                'exists' => $current !== null,
                'hash' => DesignEditor::hash($current),
                'path' => DesignEditor::path(),
                'readOnly' => $refusal !== null,
                'readOnlyWhy' => $refusal,
                'endpoint' => UrlHelper::cpUrl('variflow-builder/design'),
                // Craft reads a posted "action" as a controller route, so the form names its step vfbAction.
                'actionParam' => 'vfbAction',
                'csrf' => $request->getCsrfToken(),
                'revisions' => $revisions,
                // "Use the starter kit's values": the kit's design file.
                'starter' => (string) @file_get_contents(dirname(__DIR__, 2) . '/starter/_sections/design.json'),
                'strings' => DesignEditor::strings(),
            ],
        ]);
    }

    /** @param array<string, mixed> $data */
    private function answer(array $data, int $status = 200): Response
    {
        $response = $this->asJson($data);
        $response->setStatusCode($status);
        $response->getHeaders()->set('Cache-Control', 'no-store');

        return $response;
    }
}
