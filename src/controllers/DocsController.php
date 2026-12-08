<?php

namespace BisonDigital\VariflowBuilder\Craft\controllers;

use BisonDigital\VariflowBuilder\Library\Docs\DocsGuide;
use craft\helpers\UrlHelper;
use craft\web\Controller;
use yii\web\NotFoundHttpException;
use yii\web\Response;

/**
 * Builder's user guide inside the CP (BC6; EE's Docs route, and Tokens for Craft's DocsController):
 * variflow-builder/docs/<page>. Built into craft-builder/docs/site/cp.json by
 * tools/docs-site/build.php --guide=builder-craft. Builder's own copy of the guide class
 * (Library/Docs) and its own styles (templates/docs.twig), so it works without Variflow Tokens.
 * ?img=x.webp serves the guide's images, if it has any.
 * Anyone who can open the plugin may read it.
 */
class DocsController extends Controller
{
    private const DIR = __DIR__ . '/../../docs/site';

    public function beforeAction($action): bool
    {
        $this->requireCpRequest();
        $this->requirePermission('accessPlugin-variflow-builder');

        return parent::beforeAction($action);
    }

    public function actionIndex(string $page = ''): Response
    {
        $img = $this->request->getQueryParam('img');
        if (is_string($img) && $img !== '') {
            return $this->image($img);
        }
        $guide = DocsGuide::load(self::DIR);
        $vars = ['selectedSubnavItem' => 'docs'];
        if ($guide === null) {
            return $this->renderTemplate('variflow-builder/docs', $vars + ['title' => 'Docs', 'guide' => null]);
        }
        $slug = $page === '' ? 'index' : $page;
        $entry = $guide->page($slug);
        if ($entry === null) {
            throw new NotFoundHttpException(sprintf('There is no page "%s" in the guide.', $slug));
        }
        $link = static fn (string $s): string => UrlHelper::cpUrl($s === 'index' ? 'variflow-builder/docs' : 'variflow-builder/docs/' . $s);
        [$prev, $next] = $guide->around($slug);
        $links = [];
        foreach (array_merge(...array_values($guide->nav())) as $s) {
            $links[$s] = $link($s);
        }

        return $this->renderTemplate('variflow-builder/docs', $vars + [
            'title' => (string) ($entry['title'] ?? $slug),
            'crumbs' => $slug === 'index' ? [] : [['label' => 'Docs', 'url' => $link('index')]],
            'guide' => $guide,
            'slug' => $slug,
            'page' => $entry,
            'html' => DocsGuide::rewrite((string) ($entry['html'] ?? ''), $link, fn (string $file): string => $this->imageUrl($file)),
            'links' => $links,
            'prev' => $prev,
            'next' => $next,
        ]);
    }

    private function imageUrl(string $file): string
    {
        $path = DocsGuide::imagePath(self::DIR, $file);

        return UrlHelper::cpUrl('variflow-builder/docs', ['img' => $file, 'v' => $path === null ? '0' : substr((string) md5_file($path), 0, 10)]);
    }

    private function image(string $file): Response
    {
        $path = DocsGuide::imagePath(self::DIR, $file);
        if ($path === null) {
            throw new NotFoundHttpException('There is no such image in the guide.');
        }
        $this->response->getHeaders()
            ->set('Cache-Control', 'private, max-age=31536000, immutable')
            ->set('X-Content-Type-Options', 'nosniff');

        return $this->response->sendFile($path, $file, ['mimeType' => 'image/webp', 'inline' => true]);
    }
}
