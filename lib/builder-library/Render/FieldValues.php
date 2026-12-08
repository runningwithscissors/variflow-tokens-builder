<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Render;

use BisonDigital\VariflowBuilder\Library\Parts\Field;

/**
 * A field's value as partial variables, escaped for HTML. Each field gives
 * {vfb:field:<name>} and, by type, more ({vfb:field:<name>:url}, …). Every variable is also
 * available without the prefix ({<name>}, {<name>:url}), as B0's guide promised.
 *
 *   text, textarea, url, select   the value, escaped (textarea also :br, line breaks as <br>)
 *   richtext                      the HTML, cleaned (no scripts, no event attributes)
 *   link                          the URL; :url, :label
 *   image                         the URL; :url, :alt (the value's alt, else the file's; "" when
 *                                 marked decorative), :title, :width, :height
 *   toggle                        "1" when on, "" when off
 *   number                        the number, or ""
 *
 * EE tag braces in values are encoded, so content can never become a tag.
 */
final class FieldValues
{
    /** @var \Closure(string): string */
    private \Closure $clean;

    /** @param (\Closure(string): string)|null $clean cleans rich text HTML (EE: its XSS filter) */
    public function __construct(private readonly ?ImageResolver $images = null, ?\Closure $clean = null)
    {
        $this->clean = $clean ?? [self::class, 'basicClean'](...);
    }

    /** @return array<string, string> suffix ("" or ":url") => value */
    public function of(Field $field, mixed $value): array
    {
        switch ($field->type) {
            case 'link':
                $url = is_array($value) ? (string) ($value['url'] ?? '') : '';
                $label = is_array($value) ? (string) ($value['label'] ?? '') : '';

                return ['' => self::attr($url), ':url' => self::attr($url), ':label' => self::text($label)];
            case 'image':
                $img = null;
                $alt = null;
                if (is_array($value)) {
                    $alt = is_string($value['alt'] ?? null) && trim($value['alt']) !== '' ? trim($value['alt']) : null;
                    if (($value['decorative'] ?? false) === true) {
                        $alt = '';
                    }
                    $value = $value['file'] ?? null;
                }
                if (is_int($value) || (is_string($value) && trim($value) !== '')) {
                    $img = $this->images?->resolve($value) ?? (is_string($value) && preg_match('#^(https?:)?/#', $value) === 1 ? ['url' => $value, 'alt' => '', 'title' => '', 'width' => '', 'height' => ''] : null);
                }

                return [
                    '' => self::attr((string) ($img['url'] ?? '')),
                    ':url' => self::attr((string) ($img['url'] ?? '')),
                    ':alt' => self::attr($img === null ? '' : (string) ($alt ?? $img['alt'] ?? '')),
                    ':title' => self::attr((string) ($img['title'] ?? '')),
                    ':width' => self::attr((string) ($img['width'] ?? '')),
                    ':height' => self::attr((string) ($img['height'] ?? '')),
                ];
            case 'richtext':
                return ['' => self::braces(($this->clean)(is_string($value) ? $value : ''))];
            case 'textarea':
                $text = self::text(is_string($value) ? $value : '');

                return ['' => $text, ':br' => nl2br($text, false)];
            case 'toggle':
                return ['' => $value === true ? '1' : ''];
            case 'number':
                return ['' => is_int($value) || is_float($value) ? (string) $value : ''];
            case 'url':
                return ['' => self::attr(is_string($value) ? $value : '')];
            default:
                return ['' => self::text(is_scalar($value) ? (string) $value : '')];
        }
    }

    /** Plain text for HTML: escaped, EE tag braces encoded. */
    public static function text(string $s): string
    {
        return self::braces(htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8'));
    }

    /** A URL for an attribute: no javascript: or data: (other than images), escaped. */
    public static function attr(string $url): string
    {
        $url = trim($url);
        if (preg_match('/^\s*(javascript|vbscript|data(?!:image\/))\s*:/i', $url) === 1) {
            $url = '';
        }

        return self::text($url);
    }

    public static function braces(string $s): string
    {
        return str_replace(['{', '}'], ['&#123;', '&#125;'], $s);
    }

    /** Without EE: drop script/style/iframe elements and on…= / javascript: attributes. */
    public static function basicClean(string $html): string
    {
        $html = (string) preg_replace('#<(script|style|iframe|object|embed)\b.*?</\1\s*>#is', '', $html);
        $html = (string) preg_replace('#<(script|style|iframe|object|embed)\b[^>]*>#i', '', $html);
        $html = (string) preg_replace('#\s+on[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#i', '', $html);

        return (string) preg_replace('#(href|src)\s*=\s*(["\'])\s*javascript:[^"\']*\2#i', '$1=$2#$2', $html);
    }
}
