<?php

namespace BisonDigital\VariflowBuilder\Craft\editor;

use BisonDigital\VariflowBuilder\Craft\content\CraftImages;
use BisonDigital\VariflowBuilder\Craft\services\Gate;
use Craft;
use craft\elements\Asset;
use craft\elements\User;
use craft\models\Volume;
use craft\web\UploadedFile;

/**
 * The editor's image field on Craft, as EE's EditorImages: what a stored value is (a thumbnail
 * and a name), the volumes an editor may drop files into, uploads (through Craft's own asset
 * saving, so the file is an asset like any other) and the site's Variflow assets. An image
 * field's "directories" is "all", a volume ID, or a volume handle or name.
 */
final class CraftEditorImages
{
    public function __construct(private readonly int $siteId, private readonly ?User $user = null)
    {
    }

    /**
     * @param list<int|string> $values
     * @return array<string, array{url: string, thumb: string, name: string, alt: string, width: string, height: string, kind: string}|null>
     */
    public function describe(array $values): array
    {
        $out = [];
        foreach (array_slice($values, 0, 200) as $value) {
            if (is_int($value) || is_string($value)) {
                $out[(string) $value] = $this->one($value);
            }
        }

        return $out;
    }

    /** @return list<array{value: string, name: string, label: string, url: string, alt: ?string}> */
    public function assets(): array
    {
        $api = Gate::service();
        if ($api === null) {
            return [];
        }
        try {
            return array_map(static fn (array $a) => [
                'value' => CraftImages::ASSET_PREFIX . $a['name'],
                'name' => $a['name'],
                'label' => $a['label'],
                'url' => $a['url'],
                'alt' => $a['alt'] ?? null,
            ], $api->namedAssets($this->siteId));
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * The volumes within $directories ("all", or volume IDs, handles or names, comma-separated as
     * the editor sends a field's list), in Craft's order.
     *
     * @return list<Volume>
     */
    public static function volumes(string $directories): array
    {
        $wanted = array_values(array_filter(array_map('trim', explode(',', $directories)), static fn (string $w) => $w !== ''));
        $all = $wanted === [] || in_array('all', $wanted, true);
        $out = [];
        foreach (Craft::$app->getVolumes()->getAllVolumes() as $volume) {
            if ($all || array_intersect([(string) $volume->id, (string) $volume->handle, (string) $volume->name], $wanted) !== []) {
                $out[] = $volume;
            }
        }

        return $out;
    }

    /**
     * Volumes the member may upload to (saveAssets), within a field's directories. "id" is the
     * volume's: a file goes in its root folder.
     *
     * @return list<array{id: int, name: string}>
     */
    public function uploadDirs(string $directories): array
    {
        $user = $this->user ?? Craft::$app->getUser()->getIdentity();
        $out = [];
        foreach (self::volumes($directories) as $volume) {
            if ($user !== null && $user->can('saveAssets:' . $volume->uid)) {
                $out[] = ['id' => (int) $volume->id, 'name' => (string) $volume->name];
            }
        }

        return $out;
    }

    private static function isAll(string $directories): bool
    {
        $wanted = array_filter(array_map('trim', explode(',', $directories)), static fn (string $w) => $w !== '');

        return $wanted === [] || in_array('all', $wanted, true);
    }

    /**
     * The asset selector modal's sources for a field's directories (null: all of them), for the
     * editor's "Choose file".
     *
     * @return list<string>|null
     */
    public static function sources(string $directories): ?array
    {
        return self::isAll($directories) ? null : array_map(static fn (Volume $v) => 'volume:' . $v->uid, self::volumes($directories));
    }

    /**
     * Saves the request's "file" upload into volume $volumeId's root folder (one of uploadDirs()),
     * as Craft's own uploader does: its file kind checks, a clashing name renamed.
     *
     * @return array{value: int, info: array<string, string>}
     *
     * @throws \InvalidArgumentException with a sentence for the editor
     */
    public function upload(string $directories, int $volumeId): array
    {
        $allowed = array_column($this->uploadDirs($directories), 'id');
        if (! in_array($volumeId, $allowed, true)) {
            throw new \InvalidArgumentException($allowed === [] ? 'You can\'t upload files here: you need permission to save assets in one of this field\'s volumes.' : 'Pick one of the volumes offered.');
        }
        $file = UploadedFile::getInstanceByName('file');
        if ($file === null || $file->error === UPLOAD_ERR_NO_FILE) {
            throw new \InvalidArgumentException('No file came with the upload.');
        }
        if ($file->error === UPLOAD_ERR_INI_SIZE || $file->error === UPLOAD_ERR_FORM_SIZE) {
            throw new \InvalidArgumentException(sprintf('That file is bigger than the server accepts (%s).', ini_get('upload_max_filesize')));
        }
        if ($file->getHasError()) {
            throw new \InvalidArgumentException('The upload didn\'t go through.');
        }
        $folder = Craft::$app->getAssets()->getRootFolderByVolumeId($volumeId) ?? throw new \InvalidArgumentException('That volume has no folder to upload to.');
        $asset = new Asset();
        $asset->tempFilePath = $file->saveAsTempFile();
        $asset->setFilename($file->name);
        $asset->newFolderId = $folder->id;
        $asset->setVolumeId($folder->volumeId);
        $asset->uploaderId = Craft::$app->getUser()->getId();
        $asset->avoidFilenameConflicts = true;
        $asset->setScenario(Asset::SCENARIO_CREATE);
        if (! Craft::$app->getElements()->saveElement($asset)) {
            throw new \InvalidArgumentException(implode(' ', $asset->getFirstErrors()) ?: 'The upload didn\'t go through.');
        }

        return ['value' => (int) $asset->id, 'info' => $this->one((int) $asset->id) ?? []];
    }

    /** @return array{url: string, thumb: string, name: string, alt: string, width: string, height: string, kind: string}|null */
    private function one(int|string $value): ?array
    {
        $key = trim((string) $value);
        if ($key === '') {
            return null;
        }
        $found = (new CraftImages($this->siteId))->resolve($key);
        if ($found === null) {
            return null;
        }
        if (str_starts_with($key, CraftImages::ASSET_PREFIX)) {
            return ['url' => $found['url'], 'thumb' => $found['url'], 'name' => $found['title'], 'alt' => $found['alt'], 'width' => '', 'height' => '', 'kind' => 'asset'];
        }
        if (! ctype_digit($key)) {
            return ['url' => $found['url'], 'thumb' => $found['url'], 'name' => basename((string) parse_url($found['url'], PHP_URL_PATH)), 'alt' => '', 'width' => '', 'height' => '', 'kind' => 'path'];
        }
        $asset = Asset::find()->id((int) $key)->siteId($this->siteId)->status(null)->one();
        $thumb = '';
        try {
            $thumb = (string) Craft::$app->getAssets()->getThumbUrl($asset, 240, 240);
        } catch (\Throwable) {
        }

        return [
            'url' => $found['url'],
            'thumb' => $thumb !== '' ? $thumb : $found['url'],
            'name' => (string) ($asset?->title ?: $asset?->filename),
            'alt' => (string) ($asset?->alt ?? ''),
            'width' => $found['width'],
            'height' => $found['height'],
            'kind' => 'file',
        ];
    }
}
