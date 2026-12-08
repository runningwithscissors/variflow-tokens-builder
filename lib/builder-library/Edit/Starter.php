<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Edit;

use BisonDigital\VariflowBuilder\Library\Parts\Part;
use BisonDigital\VariflowBuilder\Library\Parts\PartialSyntax;

/**
 * Where a new part starts: a small working section or component, or a copy of an existing part
 * under a new name. Either way it's only a draft in the edit screen until it's checked and saved.
 */
final class Starter
{
    /** $syntax: how the partial is written (EE's by default; Craft's is Twig). */
    public static function blank(string $kind, string $name, string $label, ?PartialSyntax $syntax = null): PartSource
    {
        $twig = $syntax !== null && $syntax->ext === 'twig';
        $label = trim($label) !== '' ? trim($label) : ucfirst(str_replace('_', ' ', $name));
        if ($kind === Part::SECTION) {
            $schema = [
                'name' => $name,
                'label' => $label,
                'description' => 'What this section is for, as editors see it in the Library.',
                'icon' => 'bars',
                'version' => 1,
                'fields' => [],
                'appearance' => ['look' => ['schemes' => 'all', 'default' => 'inherit']],
                'presets' => 'all',
                'content' => 'open',
            ];
            $html = $twig
                ? "{# {$label}: a section shell. Its layouts go where vfb.content is. #}\n<section {{ vfb.attrs }}>\n  {{ vfb.content }}\n</section>\n"
                : "{!-- {$label}: a section shell. Its layouts go where {vfb:content} is. --}\n<section {vfb:attrs}>\n  {vfb:content}\n</section>\n";
        } else {
            $schema = [
                'name' => $name,
                'label' => $label,
                'description' => 'What this component is for, as editors see it in the Library.',
                'icon' => 'square',
                'version' => 1,
                'fields' => [
                    ['name' => 'text', 'label' => 'Text', 'type' => 'text', 'required' => true, 'maxLength' => 200, 'inline' => true],
                ],
            ];
            $html = $twig
                ? "{# {$label}. vfb.attrs goes on the one outer element; data-vfb-field marks each inline field. #}\n<div {{ vfb.attrs }}>\n  <p data-vfb-field=\"text\">{{ vfb.field.text }}</p>\n</div>\n"
                : "{!-- {$label}. {vfb:attrs} goes on the one outer element; data-vfb-field marks each inline field. --}\n<div {vfb:attrs}>\n  <p data-vfb-field=\"text\">{vfb:field:text}</p>\n</div>\n";
        }

        return new PartSource($kind, $name, self::encode($schema), $html, $twig ? 'twig' : 'html');
    }

    /**
     * $from under a new name (and label). Its schema must be valid JSON: "name" and "label" are
     * replaced, everything else (and its order) kept.
     *
     * @throws \InvalidArgumentException when $from's schema isn't readable JSON
     */
    public static function duplicate(PartSource $from, string $name, string $label): PartSource
    {
        $data = json_decode((string) $from->json, false);
        if (! $data instanceof \stdClass) {
            throw new \InvalidArgumentException(sprintf('%s\'s settings aren\'t valid JSON, so it can\'t be copied. Fix them first.', $from->jsonFile()));
        }
        $data->name = $name;
        $data->label = trim($label) !== '' ? trim($label) : $data->label . ' (copy)';

        return new PartSource($from->kind, $name, self::encode($data), (string) $from->html, $from->ext);
    }

    /** Two-space JSON, as the site's parts are written, with a final newline. */
    public static function encode(mixed $data): string
    {
        $json = (string) json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return preg_replace_callback('/^( {4})+/m', fn (array $m) => str_repeat('  ', intdiv(strlen($m[0]), 4)), $json) . "\n";
    }
}
