<?php

namespace BisonDigital\VariflowBuilder\Craft\controllers;

use BisonDigital\VariflowBuilder\Craft\Plugin;
use BisonDigital\VariflowBuilder\Craft\services\Gate;
use BisonDigital\VariflowBuilder\Craft\services\PartEditor;
use BisonDigital\VariflowBuilder\Craft\services\Patterns;
use BisonDigital\VariflowBuilder\Craft\services\ThumbnailControl;
use BisonDigital\VariflowBuilder\Library\Edit\CheckResult;
use BisonDigital\VariflowBuilder\Library\Edit\EditConflict;
use BisonDigital\VariflowBuilder\Library\Edit\JsonKey;
use BisonDigital\VariflowBuilder\Library\Edit\LineDiff;
use BisonDigital\VariflowBuilder\Library\Edit\PartFiles;
use BisonDigital\VariflowBuilder\Library\Edit\PartSource;
use BisonDigital\VariflowBuilder\Library\Edit\PartSummary;
use BisonDigital\VariflowBuilder\Library\Edit\Revision;
use BisonDigital\VariflowBuilder\Library\Edit\Starter;
use BisonDigital\VariflowBuilder\Library\Parts\Part as PartModel;
use BisonDigital\VariflowBuilder\Library\Parts\PartialSyntax;
use Craft;
use craft\helpers\Cp;
use craft\helpers\UrlHelper;
use craft\models\Site;
use craft\web\Controller;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;
use yii\web\Response;

/**
 * Builder › Parts: every part with its issues, for the site Craft's site menu selects (Verify
 * re-reads the files), and (BC5, EE's ControlPanel/Routes/Part.php) a section's or component's
 * settings and Twig template edited in the CP:
 *
 *   parts/<kind>/<name>            the editor; POST do=check (the draft's problems, nothing
 *                                  written) or do=save. ?rev=<id> opens a revision in it; a
 *                                  deleted part opens its last version, to create it again.
 *   parts/new                      kind, name, label and a starting point, then the editor
 *   parts/<kind>/<name>/revisions  the part's revisions; ?rev=<id> compares one with the files
 *   parts/<kind>/<name>/delete     where it's used and what it would break, and a confirm
 *
 * Every write goes through PartEditor: checked first, refused on errors or when the files changed
 * on disk since they were opened, with a revision kept. Reading needs "View parts"; changing,
 * PartEditor::refusal(). The Thumbnail control's change is written into the settings' "thumbnail"
 * key before the draft is checked, so it's one save with one revision.
 */
class PartsController extends Controller
{
    public function beforeAction($action): bool
    {
        $this->requireCpRequest();
        $this->requirePermission('accessPlugin-variflow-builder');
        $this->requirePermission(Plugin::PERMISSION_PARTS);

        return parent::beforeAction($action);
    }

    public function actionIndex(): Response
    {
        $site = Cp::requestedSite() ?? Craft::$app->getSites()->getPrimarySite();
        $result = Plugin::getInstance()->parts->verify($site, $this->request->getQueryParam('verify') === '1');
        $data = $result->toArray();
        $issuesByFile = [];
        foreach ($data['issues'] as $issue) {
            $issuesByFile[(string) ($issue['file'] ?? '')][] = $issue;
        }

        return $this->renderTemplate('variflow-builder/parts', [
            'title' => 'Parts',
            'selectedSubnavItem' => 'parts',
            'result' => $data,
            'headline' => $result->headline(),
            'issuesByFile' => $issuesByFile,
            'site' => $site,
            'canEdit' => PartEditor::refusal('edit') === null,
            'canCreate' => PartEditor::refusal('create') === null,
            'editingOff' => ! PartEditor::enabled(),
            // S3: without Tokens, where the design file is and whether it exists.
            'design' => Gate::mode((int) $site->id) === Gate::MODE_DESIGN ? ['path' => Gate::designPath((int) $site->id), 'exists' => Gate::design((int) $site->id)->design->exists] : null,
            // Tokens installed, Builder still on the design file until use-tokens switches it.
            'waiting' => Gate::waiting((int) $site->id),
            'deleted' => PartEditor::enabled() ? Plugin::getInstance()->partEditor->history()->store()->deleted((int) $site->id) : [],
        ]);
    }

    // -- edit ----------------------------------------------------------------------------------------

    public function actionEdit(string $kind, string $name): Response
    {
        $site = $this->site();
        $editor = Plugin::getInstance()->partEditor;
        $current = $this->current($kind, $name);
        $mode = $current->exists() ? 'edit' : 'restore';
        $draft = $current;
        $expected = $current->hash();
        $result = null;
        $conflict = null;
        $notice = null;

        if ($this->request->getIsPost()) {
            $draft = $current->with($this->posted('schema'), $this->posted('partial'));
            $thumbError = null;
            if ($this->request->getBodyParam('thumbnail_changed') === '1') {
                try {
                    $draft = self::withThumbnail($draft, ThumbnailControl::posted($this->request->getBodyParam('thumbnail')));
                } catch (\InvalidArgumentException $e) {
                    $thumbError = $e->getMessage();
                }
            }
            $expected = (string) $this->request->getBodyParam('expected', '');
            $creating = $expected === PartSource::NONE;
            if ($this->request->getBodyParam('do') === 'check') {
                $result = $editor->check((int) $site->id, $draft);
                $notice = ['info', 'Checked. Nothing was saved.'];
            } else {
                $this->refuseUnless($creating ? 'create' : 'edit', $draft);
                try {
                    if ($thumbError !== null) {
                        throw new \RuntimeException($thumbError);
                    }
                    $result = $editor->save((int) $site->id, $draft, $expected);
                    if (! $result->blocks()) {
                        $message = $creating ? sprintf('Created %s.', $draft->name) : ($result->warnings() === [] ? sprintf('Saved %s.', $draft->name) : sprintf('Saved %s, with warnings.', $draft->name));
                        Craft::$app->getSession()->setNotice($message);

                        return $this->redirect($this->editUrl($draft->kind, $draft->name, $site));
                    }
                    $notice = ['error', 'Not saved: fix the errors below first.'];
                } catch (EditConflict $e) {
                    $conflict = ['json' => LineDiff::hunks($e->current->json, $draft->json), 'html' => LineDiff::hunks($e->current->html, $draft->html)];
                    $expected = $e->current->hash();
                    $notice = ['error', 'Not saved: the files changed on disk since you opened them. Below is what differs from yours; Save again to replace them.'];
                } catch (\RuntimeException $e) {
                    $notice = ['error', 'Not saved: ' . $e->getMessage()];
                }
            }
            $mode = $creating ? 'new' : 'edit';
        } elseif (($rev = (int) $this->request->getQueryParam('rev')) > 0) {
            $revision = $this->revision($current, $rev, $site);
            if ($revision->json !== null || $revision->html !== null) {
                $draft = $revision->source(PartialSyntax::twig()->ext);
                $mode = 'revision';
                $notice = ['info', sprintf('This is the revision from %s, not saved yet: Save makes it the current version.', Craft::$app->getFormatter()->asDatetime($revision->createdAt, 'short'))];
            }
        } elseif (! $current->exists()) {
            $last = null;
            foreach ($editor->history()->store()->list((int) $site->id, $current->kind, $current->name) as $r) {
                if ($r->json !== null || $r->html !== null) {
                    $last = $r;
                    break;
                }
            }
            if ($last === null) {
                throw new NotFoundHttpException(sprintf('There\'s no %s "%s".', $current->kind, $current->name));
            }
            $draft = $last->source(PartialSyntax::twig()->ext);
            $notice = ['info', 'This part was deleted. This is its last version: Save creates it again.'];
        }

        return $this->editor($draft, $expected, $mode, $notice, $result, $conflict, $site);
    }

    public function actionNew(): Response
    {
        $site = $this->site();
        $refusal = PartEditor::refusal('create');
        $set = Plugin::getInstance()->pages->parts((int) $site->id);
        $sources = [];
        foreach ([...$set->sections(), ...$set->components()] as $p) {
            $sources[$p->kind() . ':' . $p->name] = $p->label . ' (' . $p->name . ')';
        }
        $values = ['kind' => PartModel::COMPONENT, 'name' => '', 'label' => '', 'start' => 'blank'];
        $errors = [];
        if ($this->request->getIsPost()) {
            if ($refusal !== null) {
                throw new ForbiddenHttpException($refusal);
            }
            $values = [
                'kind' => (string) $this->request->getBodyParam('kind', ''),
                'name' => strtolower(trim((string) $this->request->getBodyParam('name', ''))),
                'label' => trim((string) $this->request->getBodyParam('label', '')),
                'start' => (string) $this->request->getBodyParam('start', 'blank'),
            ];
            $copy = $values['start'] !== 'blank' && isset($sources[$values['start']]) ? explode(':', $values['start'], 2) : null;
            $kind = $copy[0] ?? $values['kind'];
            $files = Plugin::getInstance()->partEditor->files();
            if (! PartFiles::validKind($kind)) {
                $errors['kind'] = 'Choose a section or a component.';
            }
            if (! PartFiles::validName($values['name'])) {
                $errors['name'] = 'Lowercase letters, digits and underscores, starting with a letter.';
            } elseif (PartFiles::validKind($kind) && $files->read($kind, $values['name'])->exists()) {
                $errors['name'] = sprintf('There\'s already a %s named "%s".', $kind, $values['name']);
            }
            if ($errors === []) {
                try {
                    $draft = $copy === null
                        ? Starter::blank($kind, $values['name'], $values['label'], PartialSyntax::twig())
                        : Starter::duplicate($files->read($copy[0], $copy[1]), $values['name'], $values['label']);

                    return $this->editor($draft, PartSource::NONE, 'new', ['info', sprintf('A new part, not saved yet: Save writes %s and %s.', $draft->jsonFile(), $draft->htmlFile())], null, null, $site);
                } catch (\InvalidArgumentException $e) {
                    $errors['start'] = $e->getMessage();
                }
            }
        }

        return $this->renderTemplate('variflow-builder/parts/new', [
            'title' => 'New part',
            'selectedSubnavItem' => 'parts',
            'crumbs' => [['label' => 'Parts', 'url' => UrlHelper::cpUrl('variflow-builder/parts', ['site' => $site->handle])]],
            'values' => $values,
            'errors' => $errors,
            'sources' => $sources,
            'refusal' => $refusal,
            'site' => $site,
        ]);
    }

    public function actionRevisions(string $kind, string $name): Response
    {
        $site = $this->site();
        $current = $this->current($kind, $name);
        $list = Plugin::getInstance()->partEditor->history()->store()->list((int) $site->id, $current->kind, $current->name, 1000);
        if ($list === [] && ! $current->exists()) {
            throw new NotFoundHttpException(sprintf('There\'s no %s "%s".', $current->kind, $current->name));
        }
        $compare = null;
        if (($rev = (int) $this->request->getQueryParam('rev')) > 0) {
            $r = $this->revision($current, $rev, $site);
            $compare = ['revision' => $r, 'json' => LineDiff::hunks($r->json, $current->json), 'html' => LineDiff::hunks($r->html, $current->html)];
        }
        $names = Patterns::names(array_map(static fn (Revision $r) => $r->memberId, $list));
        $label = $this->summary($current, $site)['label'] ?? $current->name;

        return $this->renderTemplate('variflow-builder/parts/revisions', [
            'title' => sprintf('Revisions of %s', $label),
            'selectedSubnavItem' => 'parts',
            'crumbs' => [['label' => 'Parts', 'url' => UrlHelper::cpUrl('variflow-builder/parts', ['site' => $site->handle])], ['label' => $label, 'url' => $this->editUrl($current->kind, $current->name, $site)]],
            'current' => $current,
            'list' => $list,
            'names' => $names,
            'compare' => $compare,
            'editUrl' => $this->editUrl($current->kind, $current->name, $site),
            'revisionsUrl' => UrlHelper::cpUrl('variflow-builder/parts/' . $current->kind . '/' . $current->name . '/revisions', ['site' => $site->handle]),
            'keep' => \BisonDigital\VariflowBuilder\Library\Edit\History::KEEP,
            'site' => $site,
        ]);
    }

    public function actionDelete(string $kind, string $name): Response
    {
        $site = $this->site();
        $editor = Plugin::getInstance()->partEditor;
        $current = $this->current($kind, $name);
        if (! $current->exists()) {
            throw new NotFoundHttpException(sprintf('There\'s no %s "%s".', $current->kind, $current->name));
        }
        $refusal = PartEditor::refusal('delete');
        $blocked = null;
        $usage = $editor->usage((int) $site->id, $current->kind, $current->name);
        $conflict = false;
        if ($this->request->getIsPost()) {
            if ($refusal !== null) {
                throw new ForbiddenHttpException($refusal);
            }
            try {
                $out = $editor->delete((int) $site->id, $current->kind, $current->name, (string) $this->request->getBodyParam('expected', ''));
                if ($out === []) {
                    Craft::$app->getSession()->setNotice(sprintf('Deleted %s. Its last version is kept: Builder › Parts › Edit can bring it back.', $current->name));

                    return $this->redirect(UrlHelper::cpUrl('variflow-builder/parts', ['site' => $site->handle]));
                }
                if ($out instanceof CheckResult) {
                    $blocked = array_map(static fn ($i) => $i->message, $out->errors());
                } else {
                    $usage = $out;
                }
            } catch (EditConflict) {
                $conflict = true;
                $current = $editor->files()->read($current->kind, $current->name);
            }
        } elseif ($usage === []) {
            $check = $editor->check((int) $site->id, $current->removed());
            $blocked = $check->blocks() ? array_map(static fn ($i) => $i->message, $check->errors()) : null;
        }
        $label = $this->summary($current, $site)['label'] ?? $current->name;

        return $this->renderTemplate('variflow-builder/parts/delete', [
            'title' => sprintf('Delete %s?', $label),
            'selectedSubnavItem' => 'parts',
            'crumbs' => [['label' => 'Parts', 'url' => UrlHelper::cpUrl('variflow-builder/parts', ['site' => $site->handle])], ['label' => $label, 'url' => $this->editUrl($current->kind, $current->name, $site)]],
            'current' => $current,
            'usage' => $usage,
            'blocked' => $blocked,
            'refusal' => $refusal,
            'conflict' => $conflict,
            'site' => $site,
        ]);
    }

    // -- helpers -------------------------------------------------------------------------------------

    /** @param array{0: string, 1: string}|null $notice @param array<string, mixed>|null $conflict */
    private function editor(PartSource $draft, string $expected, string $mode, ?array $notice, ?CheckResult $result, ?array $conflict, Site $site): Response
    {
        $editor = Plugin::getInstance()->partEditor;
        $creating = $expected === PartSource::NONE;
        $refusal = PartEditor::refusal($creating ? 'create' : 'edit') ?? $editor->files()->unwritable($draft);
        $summary = $result?->part !== null ? PartSummary::of($result->part) : $this->summary($draft, $site);
        $decoded = json_decode((string) $draft->json, true);
        $title = (string) ($summary['label'] ?? (is_array($decoded) && is_string($decoded['label'] ?? null) ? $decoded['label'] : $draft->name));
        $entries = [];
        foreach ($creating ? [] : $editor->usage((int) $site->id, $draft->kind, $draft->name) as $u) {
            $entries[] = $u + ['url' => \craft\elements\Entry::find()->id($u['entry_id'])->siteId($site->id)->status(null)->one()?->getCpEditUrl()];
        }

        return $this->renderTemplate('variflow-builder/parts/edit', [
            'title' => sprintf('Edit %s', $title),
            'selectedSubnavItem' => 'parts',
            'crumbs' => [['label' => 'Parts', 'url' => UrlHelper::cpUrl('variflow-builder/parts', ['site' => $site->handle])]],
            'draft' => $draft,
            'partTitle' => $title,
            'expected' => $expected,
            'mode' => $mode,
            'creating' => $creating,
            'notice' => $notice,
            'refusal' => $refusal,
            'result' => $result?->toArray(),
            'conflict' => $conflict,
            'summary' => $summary,
            'usage' => $entries,
            'revisions' => count($editor->history()->store()->list((int) $site->id, $draft->kind, $draft->name, 1000)),
            'liveSkipped' => Gate::tokens((int) $site->id) === null,
            'action' => $this->editUrl($draft->kind, $draft->name, $site),
            'revisionsUrl' => UrlHelper::cpUrl('variflow-builder/parts/' . $draft->kind . '/' . $draft->name . '/revisions', ['site' => $site->handle]),
            'deleteUrl' => UrlHelper::cpUrl('variflow-builder/parts/' . $draft->kind . '/' . $draft->name . '/delete', ['site' => $site->handle]),
            'canDelete' => ! $creating && PartEditor::refusal('delete') === null,
            'thumb' => $refusal === null ? ThumbnailControl::options('part', self::thumbnailOf($draft), (int) $site->id) : null,
            'site' => $site,
        ]);
    }

    private function site(): Site
    {
        return Cp::requestedSite() ?? Craft::$app->getSites()->getPrimarySite();
    }

    private function current(string $kind, string $name): PartSource
    {
        if (! PartFiles::validKind($kind) || ! PartFiles::validName($name)) {
            throw new NotFoundHttpException(sprintf('There\'s no %s "%s".', $kind, $name));
        }

        return Plugin::getInstance()->partEditor->files()->read($kind, $name);
    }

    private function revision(PartSource $current, int $id, Site $site): Revision
    {
        $r = Plugin::getInstance()->partEditor->history()->store()->get($id);
        if ($r === null || $r->siteId !== (int) $site->id || $r->kind !== $current->kind || $r->name !== $current->name) {
            throw new NotFoundHttpException('There\'s no such revision of this part.');
        }

        return $r;
    }

    private function refuseUnless(string $what, PartSource $draft): void
    {
        $refusal = PartEditor::refusal($what) ?? Plugin::getInstance()->partEditor->files()->unwritable($draft);
        if ($refusal !== null) {
            throw new ForbiddenHttpException($refusal);
        }
    }

    /** The part as the loader reads it now (its Library entry and sidebar), or null. @return array<string, mixed>|null */
    private function summary(PartSource $part, Site $site): ?array
    {
        try {
            $set = Plugin::getInstance()->pages->parts((int) $site->id);
        } catch (\Throwable) {
            return null;
        }
        $found = $part->isSection() ? $set->section($part->name) : $set->component($part->name);

        return $found === null ? null : PartSummary::of($found);
    }

    /** A posted file, raw, with Unix line endings. */
    private function posted(string $key): string
    {
        return str_replace(["\r\n", "\r"], "\n", (string) $this->request->getBodyParam($key, ''));
    }

    /** The draft with its settings' "thumbnail" set (or removed: null), after its icon. */
    private static function withThumbnail(PartSource $draft, ?string $thumbnail): PartSource
    {
        return $draft->with(JsonKey::set((string) $draft->json, 'thumbnail', $thumbnail, ['icon', 'description', 'label', 'name']), (string) $draft->html);
    }

    private static function thumbnailOf(PartSource $draft): ?string
    {
        $decoded = json_decode((string) $draft->json, true);
        $v = is_array($decoded) ? ($decoded['thumbnail'] ?? null) : null;

        return is_int($v) || is_string($v) ? (string) $v : null;
    }

    private function editUrl(string $kind, string $name, Site $site): string
    {
        return UrlHelper::cpUrl('variflow-builder/parts/' . $kind . '/' . $name, ['site' => $site->handle]);
    }
}
