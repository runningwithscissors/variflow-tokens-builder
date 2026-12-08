<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Parts;

/**
 * B7: a site's own icon, _sections/icons/<name>.svg, as IconSanitizer left it: the root's viewBox
 * and paint, and the inner markup. What the editor gets (toArray()) draws it in its own <svg>.
 */
final class SiteIcon
{
    /**
     * @param array<string, string> $attrs   the root's kept paint (fill, stroke, stroke-width…)
     * @param list<string>          $removed what cleaning dropped, in words
     */
    public function __construct(
        public readonly string $name,
        public readonly string $file,
        public readonly string $viewBox,
        public readonly array $attrs,
        public readonly string $body,
        public readonly array $removed = [],
        public readonly bool $keepColors = false,
    ) {
    }

    /** The cleaned SVG as one string. */
    public function markup(): string
    {
        $open = '<svg viewBox="' . htmlspecialchars($this->viewBox, ENT_QUOTES | ENT_XML1) . '"';
        foreach ($this->attrs as $k => $v) {
            $open .= ' ' . $k . '="' . htmlspecialchars($v, ENT_QUOTES | ENT_XML1) . '"';
        }

        return $open . '>' . $this->body . '</svg>';
    }

    /** For the editor's boot data: {viewBox, attrs, body}. @return array{viewBox: string, attrs: object, body: string} */
    public function toArray(): array
    {
        return ['viewBox' => $this->viewBox, 'attrs' => (object) $this->attrs, 'body' => $this->body];
    }
}
