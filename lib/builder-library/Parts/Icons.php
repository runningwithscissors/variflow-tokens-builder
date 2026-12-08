<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Parts;

/**
 * B7: which drawing a part gets in the editor (the Library, Plan and the canvas's label tab). The
 * editor's components/src/builder/icons.js partIcon() follows the same order:
 *
 *   1. a site icon: _sections/icons/<icon>.svg for the schema's "icon" (it wins over Builder's own
 *      drawing of the same name; verify notes that)
 *   2. Builder's own drawing of that name (BUILTIN: icons.js's names and aliases)
 *   3. Builder's drawing named after the part ("heading" for a part called heading)
 *   4. the kind's (section, component, pattern)
 *
 * An "icon" that's neither a site icon nor one of Builder's is icon_missing (a warning): the part
 * falls back to 3 or 4.
 */
final class Icons
{
    /** Every name icons.js draws, aliases included. A test keeps the two in step. */
    public const BUILTIN = [
        'accordion', 'actions', 'arrow-down', 'arrow-left', 'arrow-right', 'arrow-right-long', 'arrow-up',
        'band', 'bars', 'book', 'book-open', 'building', 'bullhorn', 'button', 'buttons', 'calendar',
        'calendar-days', 'canvas', 'card', 'cards', 'caret', 'caret-right', 'check', 'circle-play', 'clone',
        'close', 'code', 'column', 'columns3', 'company', 'component', 'copy', 'cta', 'cube', 'desktop',
        'divider', 'download', 'downloads', 'droplet', 'envelope', 'eye', 'feature', 'feature_list',
        'features', 'file', 'file-arrow-down', 'film', 'footer', 'footer_section', 'form', 'gallery', 'grid',
        'grip', 'grip-lines', 'hand-pointer', 'heading', 'hero', 'home', 'house', 'hr', 'image', 'info',
        'layout', 'lines', 'link', 'list', 'list-ol', 'list-ul', 'location', 'location-dot', 'lock', 'map',
        'map-location-dot', 'map-pin', 'megaphone', 'minus', 'more', 'more-link', 'motion', 'mountain', 'move',
        'newsletter', 'newspaper', 'organisation', 'organization', 'out', 'palette', 'panel', 'paragraph',
        'parent', 'pattern', 'people', 'person-hiking', 'phone', 'photo', 'picture', 'place', 'plan', 'play', 'plus',
        'quote', 'quote-left', 'quote-right', 'redo', 'reload', 'rows', 'scheme', 'search', 'section',
        'square', 'star', 'swap', 'swatchbook', 'table', 'table-columns', 'tablet', 'tag', 'target', 'team',
        'testimonial', 'text', 'token', 'trash', 'undo', 'unlock', 'user-group', 'users', 'variant', 'venue', 'video',
        'warning', 'window-maximize', 'window-minimize',
    ];

    public const SITE = 'site';
    public const OWN = 'builtin';
    public const TYPE = 'type';
    public const KIND = 'kind';

    public static function builtin(?string $name): bool
    {
        return $name !== null && in_array(strtolower($name), self::BUILTIN, true);
    }

    /**
     * What a part's icon comes from: {source, name}: site (the file's name), builtin (the schema's
     * icon), type (the part's name) or kind.
     *
     * @param array<string, mixed> $site site icons by name (anything set counts as there)
     * @return array{source: string, name: string}
     */
    public static function resolve(?string $icon, string $partName, string $kind, array $site): array
    {
        if ($icon !== null && isset($site[$icon])) {
            return ['source' => self::SITE, 'name' => $icon];
        }
        if (self::builtin($icon)) {
            return ['source' => self::OWN, 'name' => strtolower((string) $icon)];
        }
        if (self::builtin($partName)) {
            return ['source' => self::TYPE, 'name' => strtolower($partName)];
        }

        return ['source' => self::KIND, 'name' => self::builtin($kind) ? $kind : 'component'];
    }
}
