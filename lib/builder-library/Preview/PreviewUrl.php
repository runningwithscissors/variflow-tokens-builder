<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Preview;

/**
 * Which page the editor's live canvas shows for an entry, by EE's own Live Preview rule
 * (LivePreview::preview()):
 *
 *   1. the entry's page URI, from Structure or EE's Pages module (site_pages), wins;
 *   2. else the channel's preview URL (Channel › Settings), with {url_title} and {entry_id};
 *   3. else there's nothing to preview: the canvas says so and the editor shows the structure.
 *
 * A channel whose Live Preview is turned off has none. A channel preview URL with spaces in it
 * isn't a URL: Structure writes "Managed by Structure - …" there for its channels, and a new
 * entry (no page URI yet) mustn't preview that.
 */
final class PreviewUrl
{
    public const PAGES = 'pages';
    public const CHANNEL = 'channel';

    /** No page URI and no channel preview URL. */
    public const NONE = 'none';
    /** The channel's Live Preview is turned off. */
    public const OFF = 'off';

    /**
     * @return array{source: ?string, uri: ?string, reason: ?string}
     */
    public static function resolve(bool $allowPreview, ?string $channelUrl, ?string $pageUri, string $urlTitle = '', int $entryId = 0): array
    {
        if (! $allowPreview) {
            return ['source' => null, 'uri' => null, 'reason' => self::OFF];
        }
        $pageUri = $pageUri === null ? '' : trim($pageUri);
        if ($pageUri !== '') {
            return ['source' => self::PAGES, 'uri' => $pageUri, 'reason' => null];
        }
        $channelUrl = $channelUrl === null ? '' : trim($channelUrl);
        if ($channelUrl !== '' && preg_match('/\s/', $channelUrl) !== 1) {
            // EE puts the entry ID in for an empty url_title, so it never previews the wrong page.
            $title = $urlTitle !== '' ? $urlTitle : ($entryId > 0 ? (string) $entryId : '');

            return ['source' => self::CHANNEL, 'uri' => str_replace(['{url_title}', '{entry_id}'], [$title, (string) $entryId], $channelUrl), 'reason' => null];
        }

        return ['source' => null, 'uri' => null, 'reason' => self::NONE];
    }
}
