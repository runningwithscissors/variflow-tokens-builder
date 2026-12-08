<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Parts;

/**
 * B7: a site icon's SVG (_sections/icons/<name>.svg), cleaned for the editor. The file is parsed
 * as XML with DOM and rebuilt from a strict allow-list; nothing else survives:
 *
 *   elements    svg (the root), g, path, circle, ellipse, line, polyline, polygon, rect, title
 *   attributes  geometry (d, x, y, width, height, cx, cy, r, rx, ry, x1, y1, x2, y2, points,
 *               pathLength), fill*, clip-rule, stroke*, transform, opacity; viewBox on the root
 *
 * Everything else goes, with its contents: script, style, foreignObject, use, image, defs, text,
 * animation, every on* attribute, every href (xlink: or not), style="…", class, id. A value with
 * url( or a colon in it goes too, so nothing can point outside the icon. Files over MAX_BYTES,
 * malformed XML, a DOCTYPE with entities, a root that isn't <svg> and an icon with nothing left to
 * draw are refused (null markup, with why).
 *
 * Colours: a fixed fill or stroke becomes currentColor, so the icon takes the CP's text colour in
 * both themes as Builder's own do, unless the root has data-vfb-keep-colors (then colours stay,
 * when they're plain colours). Size and stroke match the built-ins where the file doesn't say:
 * a 24-unit viewBox, a 1.75 stroke, round caps and joins (the editor's <svg> sets those; the
 * root's own fill, stroke and stroke-width override them). The output is the root's attributes and
 * the inner markup, which the editor wraps in its own <svg class="vfb-i" aria-hidden="true">.
 *
 * `removed` lists what was dropped, in words, for verify; `quiet` drops (namespaces, ids, classes,
 * the root's width and height, comments, editor metadata) aren't listed: every exported SVG has
 * them and they change nothing.
 */
final class IconSanitizer
{
    /** The largest icon file read: 16 KB. */
    public const MAX_BYTES = 16384;

    public const ELEMENTS = ['svg', 'g', 'path', 'circle', 'ellipse', 'line', 'polyline', 'polygon', 'rect', 'title'];

    private const GEOMETRY = ['d', 'x', 'y', 'width', 'height', 'cx', 'cy', 'r', 'rx', 'ry', 'x1', 'y1', 'x2', 'y2', 'points', 'pathLength'];
    private const PAINT = ['fill', 'fill-rule', 'fill-opacity', 'clip-rule', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'stroke-miterlimit', 'stroke-dasharray', 'stroke-dashoffset', 'stroke-opacity', 'opacity'];
    /** What the root keeps: its coordinate system and paint the children inherit. */
    private const ROOT = ['viewBox', 'fill', 'fill-rule', 'fill-opacity', 'clip-rule', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'stroke-miterlimit', 'stroke-dasharray', 'stroke-opacity', 'opacity'];

    /** Dropped without a word: what exports carry and nothing draws. */
    private const QUIET_ATTRIBUTES = ['id', 'class', 'version', 'xml:space', 'xmlns', 'baseProfile', 'enable-background', 'data-name', 'preserveAspectRatio', 'focusable', 'aria-hidden', 'role'];
    private const QUIET_ELEMENTS = ['desc', 'metadata'];

    private const SHAPES = ['path', 'circle', 'ellipse', 'line', 'polyline', 'polygon', 'rect'];

    public const KEEP_COLORS = 'data-vfb-keep-colors';

    /** Built-ins' defaults (components/src/builder/icons.js): where the file doesn't set them. */
    public const DEFAULT_VIEWBOX = '0 0 24 24';

    /** @var list<string> */
    private array $removed = [];
    private bool $keepColors = false;
    private int $shapes = 0;

    /**
     * @return array{markup: ?string, viewBox: ?string, attrs: array<string, string>, body: ?string, removed: list<string>, refused: ?string, keepColors: bool}
     */
    public static function clean(string $svg): array
    {
        return (new self())->run($svg);
    }

    /** @return array{markup: ?string, viewBox: ?string, attrs: array<string, string>, body: ?string, removed: list<string>, refused: ?string, keepColors: bool} */
    private function run(string $svg): array
    {
        $refuse = fn (string $why): array => ['markup' => null, 'viewBox' => null, 'attrs' => [], 'body' => null, 'removed' => [], 'refused' => $why, 'keepColors' => false];
        if (strlen($svg) > self::MAX_BYTES) {
            return $refuse(sprintf('It\'s %s; an icon is at most 16 KB.', self::size(strlen($svg))));
        }
        if (trim($svg) === '') {
            return $refuse('The file is empty.');
        }
        if (stripos($svg, '<!ENTITY') !== false) {
            return $refuse('It declares XML entities, which icons don\'t need.');
        }
        $doc = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try {
            // No network, no entity substitution, no DTD loading.
            $ok = $doc->loadXML($svg, LIBXML_NONET | LIBXML_NOBLANKS | LIBXML_NOWARNING | LIBXML_NOERROR);
            $error = libxml_get_last_error();
            libxml_clear_errors();
        } finally {
            libxml_use_internal_errors($previous);
        }
        if (! $ok || $doc->documentElement === null) {
            return $refuse('It isn\'t well-formed XML' . ($error ? ' (line ' . $error->line . ': ' . trim($error->message) . ')' : '') . '.');
        }
        $root = $doc->documentElement;
        if (self::local($root) !== 'svg') {
            return $refuse(sprintf('Its root element is <%s>, not <svg>.', $root->nodeName));
        }
        $this->keepColors = $root->hasAttribute(self::KEEP_COLORS);

        // The root: viewBox (or one from width and height), and the paint its children inherit.
        $attrs = [];
        $viewBox = null;
        foreach (self::attributes($root) as $name => $value) {
            if ($name === self::KEEP_COLORS || in_array($name, ['width', 'height', 'x', 'y'], true) || self::quietAttribute($name)) {
                continue;
            }
            if ($name === 'viewBox') {
                if (preg_match('/^\s*-?[\d.]+(?:[\s,]+-?[\d.]+){3}\s*$/', $value) === 1) {
                    $viewBox = trim((string) preg_replace('/[\s,]+/', ' ', $value));
                } else {
                    $this->removed[] = 'viewBox "' . self::short($value) . '" (not four numbers)';
                }
                continue;
            }
            if (! in_array($name, self::ROOT, true)) {
                $this->removed[] = self::attrWords($name, 'svg');
                continue;
            }
            $clean = $this->value($name, $value, 'svg');
            if ($clean !== null) {
                $attrs[$name] = $clean;
            }
        }
        if ($viewBox === null) {
            $w = self::number($root->getAttribute('width'));
            $h = self::number($root->getAttribute('height'));
            $viewBox = $w !== null && $h !== null && $w > 0 && $h > 0 ? '0 0 ' . self::num($w) . ' ' . self::num($h) : self::DEFAULT_VIEWBOX;
        }

        $body = '';
        foreach ($root->childNodes as $child) {
            $body .= $this->node($child);
        }
        if ($this->shapes === 0) {
            return $refuse('Nothing is left to draw once it\'s cleaned' . ($this->removed === [] ? '' : ' (removed: ' . implode(', ', array_unique($this->removed)) . ')') . '.');
        }
        $open = '<svg viewBox="' . self::esc($viewBox) . '"';
        foreach ($attrs as $k => $v) {
            $open .= ' ' . $k . '="' . self::esc($v) . '"';
        }

        return [
            'markup' => $open . '>' . $body . '</svg>',
            'viewBox' => $viewBox,
            'attrs' => $attrs,
            'body' => $body,
            'removed' => array_values(array_unique($this->removed)),
            'refused' => null,
            'keepColors' => $this->keepColors,
        ];
    }

    private function node(\DOMNode $node): string
    {
        if ($node instanceof \DOMText && ! $node instanceof \DOMCdataSection) {
            return ''; // whitespace and stray text between shapes draw nothing
        }
        if ($node instanceof \DOMComment || $node instanceof \DOMProcessingInstruction) {
            return '';
        }
        if (! $node instanceof \DOMElement) {
            if ($node instanceof \DOMCdataSection) {
                $this->removed[] = 'a CDATA section';
            }

            return '';
        }
        $name = self::local($node);
        if (! in_array($name, self::ELEMENTS, true) || $name === 'svg') {
            $quiet = in_array($name, self::QUIET_ELEMENTS, true) || str_contains($node->nodeName, ':');
            if (! $quiet) {
                $holds = false;
                foreach ($node->childNodes as $c) {
                    $holds = $holds || $c instanceof \DOMElement;
                }
                $this->removed[] = '<' . ($node->localName ?? $name) . '>' . ($holds ? ' and what it held' : '');
            }

            return '';
        }
        if ($name === 'title') {
            return '<title>' . self::esc(trim($node->textContent)) . '</title>';
        }
        if (in_array($name, self::SHAPES, true)) {
            $this->shapes++;
        }
        $out = '<' . $name;
        foreach (self::attributes($node) as $attr => $value) {
            if (self::quietAttribute($attr)) {
                continue;
            }
            if (! in_array($attr, self::GEOMETRY, true) && ! in_array($attr, self::PAINT, true) && $attr !== 'transform') {
                $this->removed[] = self::attrWords($attr, $name);
                continue;
            }
            $clean = $this->value($attr, $value, $name);
            if ($clean !== null) {
                $out .= ' ' . $attr . '="' . self::esc($clean) . '"';
            }
        }
        $inner = '';
        foreach ($node->childNodes as $child) {
            $inner .= $this->node($child);
        }

        return $inner === '' ? $out . '/>' : $out . '>' . $inner . '</' . $name . '>';
    }

    /** An allowed attribute's value, cleaned: null drops it (with a word in `removed`). */
    private function value(string $attr, string $value, string $element): ?string
    {
        $value = trim($value);
        if (strlen($value) > 8000 || preg_match('/url\s*\(|[:;<>"\'\\\\&@{}]|expression|javascript/i', $value) === 1) {
            $this->removed[] = sprintf('%s="%s" on <%s> (it refers to something outside the icon)', $attr, self::short($value), $element);

            return null;
        }
        if ($attr === 'fill' || $attr === 'stroke') {
            $v = strtolower($value);
            if ($v === 'none' || $v === 'currentcolor' || $v === 'inherit' || $v === 'transparent') {
                return $v === 'currentcolor' ? 'currentColor' : $v;
            }
            if (! self::isColour($v)) {
                $this->removed[] = sprintf('%s="%s" on <%s> (not a colour)', $attr, self::short($value), $element);

                return null;
            }

            return $this->keepColors ? $value : 'currentColor';
        }

        return $value;
    }

    /** A plain colour: #rgb(a), #rrggbb(aa), rgb()/rgba()/hsl()/hsla() or a CSS colour keyword. */
    public static function isColour(string $v): bool
    {
        return preg_match('/^#(?:[0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/i', $v) === 1
            || preg_match('/^(?:rgb|rgba|hsl|hsla)\(\s*[-\d.%\s,\/deg]+\)$/i', $v) === 1
            || preg_match('/^[a-z]{3,20}$/i', $v) === 1;
    }

    /** @return array<string, string> qualified name => value */
    private static function attributes(\DOMElement $el): array
    {
        $out = [];
        foreach ($el->attributes ?? [] as $a) {
            $out[$a->nodeName] = (string) $a->nodeValue;
        }

        return $out;
    }

    private static function quietAttribute(string $name): bool
    {
        return in_array($name, self::QUIET_ATTRIBUTES, true) || str_starts_with($name, 'xmlns') || str_starts_with($name, 'data-') || str_starts_with($name, 'sodipodi:') || str_starts_with($name, 'inkscape:');
    }

    private static function attrWords(string $name, string $element): string
    {
        if (str_starts_with(strtolower($name), 'on')) {
            return sprintf('the %s handler on <%s>', $name, $element);
        }
        if ($name === 'href' || str_ends_with($name, ':href')) {
            return sprintf('%s on <%s>', $name, $element);
        }

        return sprintf('%s on <%s>', $name, $element);
    }

    private static function local(\DOMNode $node): string
    {
        return strtolower((string) ($node->localName ?? $node->nodeName));
    }

    private static function number(string $v): ?float
    {
        return preg_match('/^\s*([\d.]+)\s*(px)?\s*$/', $v, $m) === 1 ? (float) $m[1] : null;
    }

    private static function num(float $n): string
    {
        return rtrim(rtrim(number_format($n, 3, '.', ''), '0'), '.');
    }

    private static function esc(string $v): string
    {
        return htmlspecialchars($v, ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function short(string $v): string
    {
        return mb_strlen($v) > 40 ? mb_substr($v, 0, 37) . '…' : $v;
    }

    private static function size(int $bytes): string
    {
        return $bytes >= 1024 ? sprintf('%.1f KB', $bytes / 1024) : $bytes . ' bytes';
    }
}
