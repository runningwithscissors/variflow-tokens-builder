<?php

namespace BisonDigital\VariflowBuilder\Craft\services;

use BisonDigital\VariflowBuilder\Craft\fields\BuilderField;
use BisonDigital\VariflowBuilder\Craft\web\EditorAsset;
use BisonDigital\VariflowBuilder\Library\Page\PageTree;
use BisonDigital\VariflowBuilder\Library\Preview\Bridge;
use Craft;
use craft\base\ElementInterface;
use craft\elements\Entry;
use craft\helpers\ElementHelper;
use craft\helpers\StringHelper;
use craft\helpers\UrlHelper;

/**
 * The live canvas in Craft (BC4). EE's canvas posts the publish form to Live Preview; Craft's
 * Preview renders what's saved (the entry, its draft or the editor's provisional draft), so the
 * editor's unsaved tree takes another way in:
 *
 *   1. the editor posts the tree and its bridge token (editor/preview); Builder keeps the tree in
 *      Craft's cache for an hour, under the token, the entry, the field and the site, with the
 *      CP's origin, and answers with the entry's preview target, signed as Craft's own Preview
 *      signs it (a preview token for the entry or its draft, x-craft-preview) plus vfb_bridge;
 *   2. the frame loads that URL; in that preview request (and only there: Craft has checked the
 *      token, the element is `previewing`), the field renders the kept tree with the canvas's
 *      markers instead of its own value, and adds the bridge script (Library\Preview\Bridge).
 *
 * Visitors never get either: no preview token, no tree; no kept tree for that token, the
 * field's own value and no bridge.
 */
final class Canvas
{
    public const TTL = 3600;

    private static bool $bridgeSent = false;

    /**
     * What the editor's canvas shows for an entry: the first of its section's preview targets with
     * a URL ("craft"), or why there's none ("none"), and the section's settings for an admin.
     *
     * @return array{source: ?string, uri: ?string, reason: ?string, settings: string, label?: string}
     */
    public static function info(Entry $entry): array
    {
        $section = $entry->getSection();
        $settings = '';
        if ($section !== null && Craft::$app->getUser()->getIsAdmin() && Craft::$app->getConfig()->getGeneral()->allowAdminChanges) {
            $settings = UrlHelper::cpUrl('settings/sections/' . $section->id);
        }
        try {
            $targets = $entry->getPreviewTargets();
        } catch (\Throwable $e) {
            Pages::log('Variflow Builder: the entry\'s preview targets failed: ' . $e->getMessage());
            $targets = [];
        }
        foreach ($targets as $t) {
            if (is_string($t['url'] ?? null) && $t['url'] !== '') {
                return ['source' => 'craft', 'uri' => $t['url'], 'reason' => null, 'settings' => $settings, 'label' => (string) ($t['label'] ?? '')];
            }
        }

        // A nested entry (a Builder field inside Matrix) has no preview of its own.
        $nested = $entry->fieldId !== null || $entry->getPrimaryOwnerId() !== null;

        return ['source' => null, 'uri' => null, 'reason' => $nested ? 'nested' : 'none', 'settings' => $nested ? '' : $settings];
    }

    /**
     * Keep the editor's tree for its canvas and answer with the URL its frame loads.
     *
     * @param array<string, mixed> $tree
     * @return array{url: string}
     */
    public static function stash(BuilderField $field, Entry $entry, int $siteId, array $tree, mixed $bridge): array
    {
        $token = Bridge::token($bridge);
        if ($token === null) {
            throw new \InvalidArgumentException('bridge is the editor\'s bridge token.');
        }
        $info = self::info($entry);
        if ($info['uri'] === null) {
            throw new \InvalidArgumentException('This entry has no page to preview.');
        }
        // The editor's origin: the request's (the CP), else the CP URL's (the console checks).
        $request = Craft::$app->getRequest();
        $origin = $request instanceof \craft\web\Request
            ? Bridge::origin($request->getHeaders()->get('Origin'), $request->getHostInfo())
            : Bridge::origin(UrlHelper::cpUrl());
        Craft::$app->getCache()->set(self::key($token, (int) $entry->getCanonicalId(), (int) $field->id, $siteId), [
            'tree' => PageTree::encode($tree),
            'origin' => $origin,
        ], self::TTL);

        $user = Craft::$app->getUser()->getIdentity();
        $provisional = $entry->getIsDraft() && $entry->isProvisionalDraft;
        $previewToken = Craft::$app->getTokens()->createPreviewToken(['preview/preview', [
            'elementType' => Entry::class,
            'canonicalId' => (int) $entry->getCanonicalId(),
            'siteId' => $siteId,
            // A provisional draft is found by its creator (as Craft's Preview does); a draft by ID.
            'draftId' => $entry->getIsDraft() && ! $provisional ? (int) $entry->draftId : null,
            'revisionId' => null,
            'userId' => $user?->id,
        ]]);
        if (! is_string($previewToken) || $previewToken === '') {
            throw new \RuntimeException('Craft couldn\'t make a preview token.');
        }
        $url = UrlHelper::urlWithParams((string) $info['uri'], [
            Craft::$app->getConfig()->getGeneral()->tokenParam => $previewToken,
            'x-craft-preview' => Craft::$app->getSecurity()->hashData(StringHelper::randomString(10)),
            Bridge::FIELD => $token,
        ]);

        return ['url' => $url];
    }

    /**
     * In the canvas's preview request: the kept tree for this element's field, and the bridge tag
     * (once per request). Null anywhere else.
     *
     * @return array{tree: array<string, mixed>, bridge: string}|null
     */
    public static function forPage(?ElementInterface $element, BuilderField $field): ?array
    {
        if ($element === null || ! $element->previewing) {
            return null;
        }
        $request = Craft::$app->getRequest();
        if ($request->getIsConsoleRequest() || ! $request->getIsSiteRequest()) {
            return null;
        }
        $token = Bridge::token($request->getQueryParam(Bridge::FIELD));
        if ($token === null || ElementHelper::isRevision($element)) {
            return null;
        }
        $kept = Craft::$app->getCache()->get(self::key($token, (int) $element->getCanonicalId(), (int) $field->id, (int) $element->siteId));
        if (! is_array($kept) || ! is_string($kept['tree'] ?? null)) {
            return null;
        }
        try {
            $tree = PageTree::decode($kept['tree']);
        } catch (\InvalidArgumentException) {
            return null;
        }
        $bridge = '';
        if (! self::$bridgeSent) {
            $bridge = Bridge::tag(self::bridgeUrl(), is_string($kept['origin'] ?? null) ? $kept['origin'] : null, $token);
            self::$bridgeSent = $bridge !== '';
        }

        return ['tree' => $tree, 'bridge' => $bridge];
    }

    /** vfb-bridge.js, published with the editor's bundle, with its modification time to bust caches. */
    public static function bridgeUrl(): ?string
    {
        $url = EditorAsset::url('vfb-bridge.js');

        return $url === null ? null : $url . '?v=' . (int) @filemtime(EditorAsset::dir() . '/vfb-bridge.js');
    }

    private static function key(string $token, int $canonicalId, int $fieldId, int $siteId): string
    {
        return 'variflow-builder:canvas:' . hash('sha256', $token . '|' . $canonicalId . '|' . $fieldId . '|' . $siteId);
    }
}
