<?php

namespace BisonDigital\VariflowBuilder\Craft\services;

use BisonDigital\VariflowBuilder\Craft\editor\CraftEditorImages;
use BisonDigital\VariflowBuilder\Craft\web\EditorAsset;
use BisonDigital\VariflowBuilder\Library\Parts\Thumbnails;
use Craft;
use craft\helpers\UrlHelper;

/**
 * The Thumbnail control on Builder › Patterns › Edit and Builder › Parts › Edit (EE's
 * ThumbnailControl): the editor bundle's <vfb-thumb-field> (the image field's Upload, Choose file
 * through Craft's asset modal, and From Assets) into the form's hidden `thumbnail` input. Its
 * buttons call the editor's images and upload endpoints in thumbnail mode (`thumbnail`: "part" or
 * "pattern"), which answer only users who may edit there. A thumbnail is stored as the asset's ID.
 */
final class ThumbnailControl
{
    /** The control's options (the data-vfb-thumb JSON), and the editor bundle on the page. @return array<string, mixed> */
    public static function options(string $mode, ?string $value, int $siteId): array
    {
        $bundle = EditorAsset::entry();
        if ($bundle !== null) {
            Craft::$app->getView()->registerJsFile($bundle, ['type' => 'module']);
        }
        $strings = [];
        foreach (Editor::strings() as $k => $v) {
            if (str_starts_with($k, 'image_') || str_starts_with($k, 'thumb_') || $k === 'session_expired' || $k === 'choose_file') {
                $strings[$k] = $v;
            }
        }
        $images = new CraftEditorImages($siteId);
        $info = null;
        if ($value !== null && $value !== '') {
            $info = $images->describe([$value])[$value] ?? null;
        }
        $url = static fn (string $what): string => UrlHelper::actionUrl('variflow-builder/editor/' . $what);

        return [
            'mode' => $mode,
            'value' => $value,
            'info' => $info,
            'endpoints' => ['images' => $url('images'), 'upload' => $url('upload')],
            'link' => ['kind' => 'craft-assets', 'sources' => CraftEditorImages::sources('all')],
            'uploads' => $images->uploadDirs('all'),
            'assets' => $images->assets() !== [],
            'bundle' => $bundle !== null,
            'strings' => $strings,
            'base' => ['site_id' => $siteId],
        ];
    }

    /** The posted value as a reference to store, or null to remove it. Throws on one that isn't a reference. */
    public static function posted(mixed $value): ?string
    {
        $v = trim((string) $value);
        if ($v === '') {
            return null;
        }
        if (! Thumbnails::valid($v)) {
            throw new \InvalidArgumentException('That isn\'t a thumbnail: choose an image.');
        }

        return $v;
    }
}
