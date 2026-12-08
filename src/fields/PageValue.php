<?php

namespace BisonDigital\VariflowBuilder\Craft\fields;

use BisonDigital\VariflowBuilder\Craft\Plugin;
use BisonDigital\VariflowBuilder\Craft\services\Canvas;
use BisonDigital\VariflowBuilder\Craft\services\Pages;
use BisonDigital\VariflowBuilder\Library\Page\PageTree;
use BisonDigital\VariflowBuilder\Library\Render\FieldValues;
use craft\base\ElementInterface;
use Twig\Markup;

/**
 * A Builder field's value: the page tree, rendered on demand. In a template:
 *
 *   {{ entry.pageBuilder }}                       every section's HTML
 *   {% for s in entry.pageBuilder.sections %}     each section: html, id, type, look, pattern,
 *     {{ s.html }}                                heading, anchor
 *   {% endfor %}
 *   {{ entry.pageBuilder.outline }}               a list of the sections' headings
 *   {{ entry.pageBuilder.totalSections }}         how many render
 *
 * It's Markup, so Twig prints the HTML as it is; empty (no sections) is false in {% if %}.
 * Rendered once per value per request.
 *
 * In the editor's live canvas (a Craft preview request the editor made, services\Canvas) it
 * renders the editor's unsaved tree instead, with the canvas's markers, and carries the bridge
 * script after the last section.
 */
final class PageValue extends Markup implements \JsonSerializable
{
    /** @var list<array<string, string>>|null */
    private ?array $rendered = null;

    /** The canvas's bridge tag when the page has no sections to carry it. */
    private string $bridge = '';

    /**
     * @param array<string, mixed> $tree
     * @param string|null $unreadable why the value given couldn't be read as a page (the tree is then blank), so saving refuses it
     */
    public function __construct(public readonly array $tree, private readonly ?BuilderField $field = null, private readonly ?ElementInterface $element = null, public readonly ?string $unreadable = null)
    {
        parent::__construct('', 'UTF-8');
    }

    public function isEmpty(): bool
    {
        return PageTree::sections($this->tree) === [];
    }

    /** @return list<array<string, mixed>> each section's id, type, heading, anchor and html (Markup) */
    public function getSections(): array
    {
        if ($this->rendered !== null) {
            return $this->rendered;
        }
        $canvas = $this->field === null ? null : Canvas::forPage($this->element, $this->field);
        $tree = $canvas['tree'] ?? $this->tree;
        if (PageTree::sections($tree) === [] || $this->element === null) {
            $this->bridge = $canvas['bridge'] ?? '';

            return $this->rendered = [];
        }
        try {
            $renderer = Plugin::getInstance()->pages->renderer((int) $this->element->siteId, $canvas !== null, sprintf('element #%d, field %s', (int) $this->element->id, (string) $this->field?->handle), $this->field?->fieldSettings()->maxDepth);
            $sections = $renderer->sections($tree);
            if ($canvas !== null && $canvas['bridge'] !== '') {
                if ($sections === []) {
                    $this->bridge = $canvas['bridge'];
                } else {
                    $sections[array_key_last($sections)]['html'] .= $canvas['bridge'];
                }
            }

            // Markup, so {{ section.html }} in a sections loop prints the HTML (autoescape would escape a string).
            foreach ($sections as $i => $section) {
                $sections[$i]['html'] = new Markup((string) $section['html'], 'UTF-8');
            }

            return $this->rendered = $sections;
        } catch (\Throwable $e) {
            Pages::log(sprintf('Variflow Builder: element #%d couldn\'t render: %s', (int) $this->element->id, $e->getMessage()));

            return $this->rendered = [];
        }
    }

    public function getTotalSections(): int
    {
        return count($this->getSections());
    }

    /** A plain list of section headings, linked when the section has an anchor. */
    public function getOutline(): Markup
    {
        $items = '';
        foreach ($this->getSections() as $s) {
            if ($s['heading'] === '') {
                continue;
            }
            $heading = FieldValues::text($s['heading']);
            $items .= '<li>' . ($s['anchor'] === '' ? $heading : '<a href="#' . FieldValues::text($s['anchor']) . '">' . $heading . '</a>') . '</li>';
        }

        return new Markup($items === '' ? '' : '<ul class="vfb-outline">' . $items . '</ul>', 'UTF-8');
    }

    public function __toString(): string
    {
        return implode("\n", array_column($this->getSections(), 'html')) . $this->bridge;
    }

    public function count(): int
    {
        // In a preview, the canvas's tree may differ from the stored one: count what renders.
        if ($this->element !== null && $this->element->previewing) {
            return count($this->getSections());
        }

        return $this->isEmpty() ? 0 : max(1, count(PageTree::sections($this->tree)));
    }

    public function jsonSerialize(): mixed
    {
        return $this->tree;
    }
}
