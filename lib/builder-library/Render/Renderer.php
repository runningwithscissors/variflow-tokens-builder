<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Render;

use BisonDigital\VariflowBuilder\Library\Page\NodeNames;
use BisonDigital\VariflowBuilder\Library\Page\PageTree;
use BisonDigital\VariflowBuilder\Library\Page\SavePolicy;
use BisonDigital\VariflowBuilder\Library\Parts\Component;
use BisonDigital\VariflowBuilder\Library\Parts\Control;
use BisonDigital\VariflowBuilder\Library\Parts\Spacing;
use BisonDigital\VariflowBuilder\Library\Parts\Field;
use BisonDigital\VariflowBuilder\Library\Parts\Picks;
use BisonDigital\VariflowBuilder\Library\Parts\ContentLookup;
use BisonDigital\VariflowBuilder\Library\Parts\Part;
use BisonDigital\VariflowBuilder\Library\Parts\PartSet;
use BisonDigital\VariflowBuilder\Library\Parts\Section;
use BisonDigital\VariflowBuilder\Library\Parts\TreeValidator;
use BisonDigital\VariflowBuilder\Library\Tokens\MotionPresets;
use BisonDigital\VariflowBuilder\Library\Tokens\TokenSource;

/**
 * Renders a page's tree with the site's partials.
 *
 * Each section renders its shell's partial with its layouts at {vfb:content}; a layout is
 * <div data-vf-layout="8/4" data-vf-order="…"> with one <div> per column (Variflow Tokens' layout
 * stylesheet, {exp:variflow:layout_css}, lays them out); a component renders its partial, a
 * container's children at {vfb:content}. A column's width is worked out from the presets it sits
 * in (Spans), for {vfb:narrow} and {vfb:span}.
 *
 * Robustness: the tree is checked first (TreeValidator, against the parts and the live build). A
 * node that doesn't validate (an integrity problem: B5's content problems render what they have),
 * or whose part or partial is missing or broken, renders nothing and is logged; CP members previewing see a notice in its place. Nothing a partial does can stop the
 * page: engine errors are caught the same way. data-vfb-* attributes (ids for the live canvas,
 * field markers) appear only in preview.
 *
 * In preview every node's element carries its id (data-vfb-id): {vfb:attrs} adds it where a
 * partial puts it, and otherwise it goes on the partial's first element, so the live canvas can
 * find, outline and swap every node. renderSections() renders some sections of a tree (the editor's
 * render endpoint), checked against the whole tree as a page render is.
 *
 * M3 (1.2.0): motion, with Integration API 7. A node's entrance, hover preset and stagger are
 * data-vf-enter="rise", data-vf-interact="lift" and data-vf-stagger (Variflow Tokens'
 * {exp:variflow:motion_css} styles and plays them). Each goes where the partial puts its own
 * helper ({vfb:enter}, {vfb:interact}, {vfb:stagger}), else in {vfb:attrs}, else on the
 * partial's first element. An element never gets both an entrance and a hover preset: when both
 * would land on one, the hover preset is left out (verify's motion_same_element). A layout's
 * entrance goes on its own <div data-vf-layout>.
 */
final class Renderer
{
    private const CONTENT = "\x1Bvfb-content\x1B";

    private FieldValues $values;
    private NodeNames $names;
    /** @var array<string, string> node pointer => why it doesn't validate */
    private array $invalid = [];
    private ?string $pageProblem = null;
    private int $columns = 12;
    /** @var array<string, list<int>> */
    private array $spans = [];
    /** @var array<string, string> */
    private array $outputs = [];
    private array $tree = [];
    /** @var list<string> problems found while rendering (logged) */
    public array $problems = [];

    /**
     * @param (\Closure(string): void)|null   $log   a developer-log entry
     * @param (\Closure(string): string)|null $clean rich text cleaner
     */
    public function __construct(
        private readonly PartSet $set,
        private readonly Partials $partials,
        private readonly PartialEngine $engine,
        private readonly ?TokenSource $tokens,
        private readonly ?EntrySource $entries = null,
        ?ImageResolver $images = null,
        private readonly ?\Closure $log = null,
        private readonly bool $preview = false,
        private readonly int $maxDepth = 3,
        private readonly ?ContentLookup $content = null,
        ?\Closure $clean = null,
        private readonly string $where = '',
    ) {
        $this->values = new FieldValues($images, $clean);
        $this->names = new NodeNames($set);
        $grid = $tokens?->grid();
        if ($grid !== null) {
            $this->columns = max(1, (int) $grid['columns']);
            foreach ((array) $grid['presets'] as $preset) {
                $this->spans[(string) $preset['name']] = array_map('intval', (array) $preset['spans']);
            }
        }
    }

    /** The whole page. */
    public function render(array $tree): string
    {
        return implode("\n", array_column($this->sections($tree), 'html'));
    }

    /**
     * Each section rendered, for the {my_field}…{/my_field} loop and the outline.
     *
     * @return list<array{id: string, type: string, look: string, pattern: string, html: string, heading: string, anchor: string}>
     */
    public function sections(array $tree): array
    {
        $this->tree = $tree;
        $this->check($tree);
        if ($this->pageProblem !== null) {
            $this->problem('The page', $this->pageProblem);

            return $this->preview ? [['id' => '', 'type' => '', 'look' => '', 'pattern' => '', 'html' => $this->notice('The page', $this->pageProblem), 'heading' => '', 'anchor' => '']] : [];
        }
        $out = [];
        foreach ((array) ($tree['sections'] ?? []) as $i => $node) {
            if (! is_array($node)) {
                continue;
            }
            $html = $this->section($node, "/sections/{$i}");
            if ($html === '') {
                continue;
            }
            $look = is_string($node['look'] ?? null) ? substr($node['look'], 7) : '';
            if ($look === '' && ($shell = $this->set->section((string) ($node['section'] ?? ''))) !== null && isset($shell->controls['look']) && $shell->controls['look']->default !== 'inherit') {
                $look = $shell->controls['look']->default;
            }
            $out[] = [
                'id' => (string) ($node['id'] ?? ''),
                'type' => (string) ($node['section'] ?? ''),
                'look' => $look,
                'pattern' => (string) ($node['pattern'] ?? ''),
                'html' => $html,
                'heading' => self::heading($html),
                'anchor' => self::anchor($html),
            ];
        }

        return $out;
    }

    /**
     * Sections of the tree, by id, as they render in the page: each one's HTML ("" when it isn't
     * shown, or the notice in preview). Ids the tree has no section for are left out. The tree is
     * checked once, as a whole, as a page render checks it.
     *
     * @param list<string> $ids
     * @return array<string, string>
     */
    public function renderSections(array $tree, array $ids): array
    {
        $this->tree = $tree;
        $this->check($tree);
        $want = array_flip($ids);
        $out = [];
        foreach ((array) ($tree['sections'] ?? []) as $i => $node) {
            $id = is_array($node) ? self::idOf($node) : null;
            if ($id === null || ! isset($want[$id])) {
                continue;
            }
            if ($this->pageProblem !== null) {
                $this->problem('The page', $this->pageProblem);
                $out[$id] = $this->preview ? $this->notice('The page', $this->pageProblem, 'problem', $id) : '';
                continue;
            }
            $out[$id] = $this->section($node, "/sections/{$i}");
        }

        return $out;
    }

    // -- nodes --------------------------------------------------------------------------------------

    private function section(array $node, string $p): string
    {
        $name = $this->describe($p);
        $id = self::idOf($node);
        if (isset($this->invalid[$p])) {
            return $this->skip($name, $this->invalid[$p], $id);
        }
        $part = $this->set->section((string) ($node['section'] ?? ''));
        if ($part === null) {
            return $this->skip($name, sprintf('there\'s no section shell "%s" on this site.', (string) ($node['section'] ?? '')), $id);
        }
        $content = '';
        foreach ((array) ($node['layouts'] ?? []) as $j => $layout) {
            $content .= $this->layout($layout, "{$p}/layouts/{$j}", (float) $this->columns);
        }

        return $this->partial($part, $node, $p, $content, (float) $this->columns);
    }

    private function layout(mixed $node, string $p, float $slot): string
    {
        if (! is_array($node)) {
            return '';
        }
        if (isset($this->invalid[$p])) {
            return $this->skip($this->describe($p), $this->invalid[$p], self::idOf($node));
        }
        $preset = (string) ($node['preset'] ?? '');
        // B4: custom spans ("preset": "custom", "spans": [7, 5]) put each column's span, a whole
        // number of grid columns, in its --vf-span, which Variflow Tokens' layout stylesheet reads.
        $custom = $preset === TreeValidator::CUSTOM && is_array($node['spans'] ?? null) ? array_values(array_map('intval', $node['spans'])) : null;
        $spans = $custom ?? $this->spans[$preset] ?? null;
        $attrs = ' data-vf-layout="' . FieldValues::text($preset) . '"';
        if (($node['order'] ?? null) === 'reverse') {
            $attrs .= ' data-vf-order="reverse"';
        }
        // M3: a layout's entrance (its section offers one).
        $enter = $this->motionName(MotionPresets::name($node['appearance']['entrance'] ?? null), 'entrance');
        if ($enter !== null) {
            $attrs .= ' data-vf-enter="' . FieldValues::text($enter) . '"';
        }
        if ($this->preview && is_string($node['id'] ?? null)) {
            $attrs .= ' data-vfb-id="' . FieldValues::text($node['id']) . '"';
        }
        $html = '<div' . $attrs . '>';
        foreach ((array) ($node['columns'] ?? []) as $c => $items) {
            $width = Spans::column($slot, $spans, (int) $c, $this->columns);
            $html .= $custom !== null && isset($custom[$c]) ? '<div style="--vf-span: ' . $custom[$c] . '">' : '<div>';
            foreach ((array) $items as $k => $item) {
                $html .= $this->item($item, "{$p}/columns/{$c}/{$k}", $width);
            }
            $html .= '</div>';
        }

        return $html . '</div>';
    }

    private function item(mixed $node, string $p, float $slot): string
    {
        if (PageTree::isLayout($node)) {
            return $this->layout($node, $p, $slot);
        }
        if (! PageTree::isComponent($node)) {
            return '';
        }
        $name = $this->describe($p);
        $id = self::idOf($node);
        if (isset($this->invalid[$p])) {
            return $this->skip($name, $this->invalid[$p], $id);
        }
        $part = $this->set->component((string) $node['type']);
        if ($part === null) {
            return $this->skip($name, sprintf('there\'s no component "%s" on this site.', (string) $node['type']), $id);
        }
        $content = '';
        foreach ((array) ($node['children'] ?? []) as $n => $child) {
            $content .= $this->item($child, "{$p}/children/{$n}", $slot);
        }
        $extra = [];
        if ($part->query !== null) {
            $rows = $this->query($part, $node);
            if ($rows === [] && $part->query->hideHeadingWhenEmpty) {
                return $this->preview ? $this->notice($name, 'nothing matches this query, so it\'s hidden on the site (with its heading).', 'info', $id) : '';
            }
            $extra['vfb:entries'] = $rows;
            $extra['vfb:count'] = (string) count($rows);
        } elseif (($picks = $part->entriesField()) !== null) {
            // B5.5: hand-picked entries, through the same loop and variables.
            $rows = $this->picked($part, $picks, $node);
            if ($rows === [] && ! empty($picks->options['hideHeadingWhenEmpty'])) {
                return $this->preview ? $this->notice($name, sprintf('no entries are picked (or none of them is available), so it\'s hidden on the site (with its heading).'), 'info', $id) : '';
            }
            $extra['vfb:entries'] = $rows;
            $extra['vfb:count'] = (string) count($rows);
        }

        return $this->partial($part, $node, $p, $content, $slot, $extra);
    }

    /** @param array<string, mixed> $extra */
    private function partial(Part $part, array $node, string $p, string $content, float $slot, array $extra = []): string
    {
        $name = $this->describe($p);
        $id = self::idOf($node);
        $source = $this->partials->source($part, $this->preview);
        if ($source === null) {
            return $this->skip($name, (string) $this->partials->problem($part, $this->preview), $id);
        }
        $vars = $this->variables($part, $node, $slot) + $extra;
        $vars['vfb:content'] = self::CONTENT;
        // M3: each motion attribute where the partial puts its helper, else with {vfb:attrs},
        // else on the first element; never an entrance and a hover preset on one element.
        $loose = [];
        foreach (['enter', 'interact', 'stagger'] as $helper) {
            if ($vars['vfb:' . $helper] !== '' && ! $this->partials->syntax()->uses($source, 'vfb:' . $helper)) {
                $loose[$helper] = $vars['vfb:' . $helper];
                $vars['vfb:' . $helper] = '';
            }
        }
        if (isset($loose['enter'], $loose['interact'])) {
            unset($loose['interact']);
        }
        $first = '';
        if ($loose !== []) {
            if ($this->partials->syntax()->uses($source, 'vfb:attrs')) {
                $vars['vfb:attrs'] = trim($vars['vfb:attrs'] . ' ' . implode(' ', $loose));
            } else {
                $first = implode(' ', $loose);
            }
        }
        foreach (['attrs', 'enter', 'interact', 'stagger'] as $helper) {
            if ($vars['vfb:' . $helper] === '') {
                // Nothing to add: take the space before the helper too, so the tag has no double space.
                $source = $this->partials->syntax()->dropEmpty($source, 'vfb:' . $helper);
            }
        }
        try {
            $html = $this->engine->render($source, $vars);
        } catch (\Throwable $e) {
            return $this->skip($name, sprintf('%s failed to render: %s', (string) $part->partial, $e->getMessage()), $id);
        }
        $html = Spacing::apply(trim($html), $vars['vfb:spacing']);
        if ($first !== '') {
            $html = (string) preg_replace('/^(<[a-zA-Z][a-zA-Z0-9-]*)(?=[\s>\/])/', '$1 ' . $first, $html, 1);
        }
        if ($this->preview && $id !== null) {
            $html = self::markRoot($html, $id);
        }

        return trim(str_replace(self::CONTENT, $content, $html));
    }

    /**
     * In preview, the node's id on its partial's first element, unless the partial put it
     * somewhere ({vfb:attrs}). Partials are written with one outer element; markup before the
     * first element (text) is left alone, and then nothing is marked.
     */
    public static function markRoot(string $html, string $id): string
    {
        $attr = 'data-vfb-id="' . FieldValues::text($id) . '"';
        if (str_contains($html, $attr)) {
            return $html;
        }

        return (string) preg_replace('/^(<[a-zA-Z][a-zA-Z0-9-]*)(?=[\s>\/])/', '$1 ' . $attr, $html, 1);
    }

    private static function idOf(array $node): ?string
    {
        return is_string($node['id'] ?? null) && $node['id'] !== '' ? $node['id'] : null;
    }

    // -- variables ----------------------------------------------------------------------------------

    /** {vfb:narrow}: the component's narrowLayout name in a slot narrower than its `below`, else ''. */
    public static function narrowOf(Component $part, float $slot): string
    {
        return $part->narrowLayout !== null && $slot + 0.0001 < $part->narrowLayout['below'] ? $part->narrowLayout['name'] : '';
    }

    /**
     * B6a: each component with a narrowLayout, by id: its {vfb:narrow} on this page ('' when it
     * isn't narrow), from the slot layout() and item() pass down. The editor's Plan and inspector
     * work the same out from fit.js's columnSpan(); a test keeps them agreeing.
     *
     * @return array<string, string>
     */
    public function narrows(array $tree): array
    {
        $out = [];
        $item = function (mixed $node, float $slot) use (&$item, &$layout, &$out): void {
            if (PageTree::isLayout($node)) {
                $layout($node, $slot);

                return;
            }
            if (! PageTree::isComponent($node)) {
                return;
            }
            $part = $this->set->component((string) $node['type']);
            if ($part !== null && $part->narrowLayout !== null && is_string($node['id'] ?? null)) {
                $out[$node['id']] = self::narrowOf($part, $slot);
            }
            foreach ((array) ($node['children'] ?? []) as $child) {
                $item($child, $slot);
            }
        };
        $layout = function (array $node, float $slot) use (&$item): void {
            $preset = (string) ($node['preset'] ?? '');
            $spans = $preset === TreeValidator::CUSTOM && is_array($node['spans'] ?? null) ? array_values(array_map('intval', $node['spans'])) : ($this->spans[$preset] ?? null);
            foreach ((array) ($node['columns'] ?? []) as $c => $items) {
                foreach ((array) $items as $child) {
                    $item($child, Spans::column($slot, $spans, (int) $c, $this->columns));
                }
            }
        };
        foreach (PageTree::sections($tree) as $section) {
            foreach ((array) ($section['layouts'] ?? []) as $l) {
                if (PageTree::isLayout($l)) {
                    $layout($l, (float) $this->columns);
                }
            }
        }

        return $out;
    }

    /** @return array<string, string> */
    public function variables(Part $part, array $node, float $slot): array
    {
        $vars = [
            'vfb:id' => FieldValues::text((string) ($node['id'] ?? '')),
            'vfb:type' => $part->name,
            'vfb:pattern' => FieldValues::text(is_string($node['pattern'] ?? null) ? $node['pattern'] : ''),
            'vfb:preview' => $this->preview ? 'y' : '',
            'vfb:span' => (string) (int) round($slot),
            'vfb:narrow' => '',
            'vfb:look' => '',
            'vfb:variant' => '',
            'vfb:container' => $part instanceof Section ? $part->width() : '',
            // M3: whole attributes ("data-vf-enter=\"rise\""), or "".
            'vfb:enter' => '',
            'vfb:interact' => '',
            'vfb:stagger' => '',
        ];
        if ($part instanceof Component) {
            $vars['vfb:narrow'] = self::narrowOf($part, $slot);
        }
        $fields = is_array($node['fields'] ?? null) ? $node['fields'] : [];
        foreach ($part->fields as $field) {
            $value = array_key_exists($field->name, $fields) ? $fields[$field->name] : $field->default;
            foreach ($this->values->of($field, $value) as $suffix => $v) {
                $vars['vfb:field:' . $field->name . $suffix] = $v;
                $vars[$field->name . $suffix] = $v;
            }
        }
        $attrs = [];
        $spacing = [];
        $appearance = is_array($node['appearance'] ?? null) ? $node['appearance'] : [];
        foreach ($part->controls as $name => $control) {
            $key = 'vfb:appearance:' . $name;
            switch ($control->kind) {
                case Control::LOOK:
                    $ref = is_string($node['look'] ?? null) ? $node['look'] : ($control->default === 'inherit' ? '' : 'scheme:' . $control->default);
                    $vars['vfb:look'] = $vars[$key] = FieldValues::text($ref === '' ? '' : substr($ref, 7));
                    if ($ref !== '' && ($out = $this->output($ref)) !== '') {
                        $attrs[] = $out;
                    }
                    break;
                case Control::VARIANT:
                    $ref = is_string($node['variant'] ?? null) ? $node['variant'] : $control->default;
                    $out = $this->output($ref);
                    $vars['vfb:variant'] = $vars[$key] = FieldValues::text($out);
                    if ($out !== '') {
                        $attrs[] = 'data-vf-variant="' . FieldValues::text($out) . '"';
                    }
                    break;
                case Control::CONTAINER:
                    $width = is_string($appearance[$name] ?? null) && in_array($appearance[$name], $control->allowed, true) ? $appearance[$name] : $control->default;
                    $vars['vfb:container'] = $vars[$key] = $width;
                    break;
                case Control::ENTRANCE:
                case Control::INTERACTION:
                    $chosen = $this->motionName(MotionPresets::chosen($control, $appearance), MotionPresets::KINDS[$control->kind]);
                    $chosen = $chosen !== null && $control->offers($chosen) ? $chosen : null;
                    $vars[$key] = $chosen === null ? '' : FieldValues::text($chosen);
                    $vars[$control->kind === Control::ENTRANCE ? 'vfb:enter' : 'vfb:interact'] = $chosen === null ? '' : ($control->kind === Control::ENTRANCE ? 'data-vf-enter' : 'data-vf-interact') . '="' . FieldValues::text($chosen) . '"';
                    break;
                case Control::STAGGER:
                    $on = MotionPresets::of($this->tokens) !== null && MotionPresets::staggered($control, $appearance);
                    $vars[$key] = $on ? 'y' : '';
                    $vars['vfb:stagger'] = $on ? 'data-vf-stagger' : '';
                    break;
                default:
                    $ref = is_string($appearance[$name] ?? null) ? $appearance[$name] : $control->default;
                    $out = $this->output($ref);
                    if ($control->builtin && $out !== '' && isset(Spacing::PROPERTIES[$name])) {
                        // Space above / below: an inline margin on the outer element (partial()).
                        $spacing[] = Spacing::PROPERTIES[$name] . ': ' . $out;
                    }
                    $vars[$key] = $out;
                    $vars[$key . ':var'] = str_starts_with($out, 'var(') ? $out : '';
                    $vars[$key . ':value'] = $this->output($ref, 'value');
                    $vars[$key . ':name'] = $this->output($ref, 'name');
                    $vars[$key . ':label'] = FieldValues::text($this->output($ref, 'label'));
            }
        }
        if ($this->preview && is_string($node['id'] ?? null)) {
            $attrs[] = 'data-vfb-id="' . FieldValues::text($node['id']) . '"';
        }
        $vars['vfb:attrs'] = implode(' ', $attrs);
        $vars['vfb:spacing'] = implode('; ', $spacing);

        return $vars;
    }

    /** M3: a preset's name when the live build has it, of that kind (API 7); else null. */
    private function motionName(?string $name, string $kind): ?string
    {
        if ($name === null) {
            return null;
        }
        $all = $this->motion ??= MotionPresets::of($this->tokens) ?? [];

        return ($all[$name]['kind'] ?? null) === $kind ? $name : null;
    }

    /** @var array<string, array<string, mixed>>|null the build's presets by name (M3), once */
    private ?array $motion = null;

    private function output(string $ref, string $modifier = ''): string
    {
        if ($this->tokens === null || trim($ref) === '') {
            return '';
        }

        return $this->outputs[$ref . '|' . $modifier] ??= FieldValues::braces($this->tokens->output($ref, $modifier));
    }

    // -- queries ------------------------------------------------------------------------------------

    /** @return list<array<string, mixed>> */
    private function query(Component $part, array $node): array
    {
        $q = $part->query;
        if ($q === null || $this->entries === null) {
            return [];
        }
        $values = is_array($node['query'] ?? null) ? $node['query'] : [];
        $limit = $q->limit;
        $categories = [];
        foreach ($q->controls as $name => $control) {
            $v = $values[$name] ?? null;
            if ($control['type'] === 'limit' && is_int($v)) {
                $limit = max(1, min($q->maxLimit, $v));
            } elseif ($control['type'] === 'category' && $v !== null && $v !== '' && $v !== []) {
                $categories[$name] = array_values(array_filter((array) $v, fn ($c) => is_int($c) || is_string($c)));
            }
        }
        try {
            $rows = $this->entries->entries($q, $categories, $limit);
        } catch (\Throwable $e) {
            $this->problems[] = 'query failed: ' . $e->getMessage();
            $this->log('query failed for ' . $part->name . ': ' . $e->getMessage());

            return [];
        }

        return self::rows(array_slice($rows, 0, $limit));
    }

    /**
     * B5.5: an entries field's picks, fetched in one query (EntrySource::picked()), in the
     * editor's order, without those unavailable now (deleted, closed, another channel or site,
     * scheduled, expired: the query doesn't return them), up to the field's max.
     *
     * @return list<array<string, mixed>>
     */
    private function picked(Component $part, Field $field, array $node): array
    {
        $fields = is_array($node['fields'] ?? null) ? $node['fields'] : [];
        $ids = Picks::ids($fields[$field->name] ?? []);
        if ($ids === [] || $this->entries === null) {
            return [];
        }
        try {
            $found = $this->entries->picked($ids, Picks::channels($field), Picks::statuses($field), Picks::mapped($field));
        } catch (\Throwable $e) {
            $this->problems[] = 'entries failed: ' . $e->getMessage();
            $this->log('picked entries failed for ' . $part->name . ': ' . $e->getMessage());

            return [];
        }
        $rows = [];
        foreach ($ids as $id) {
            if (isset($found[$id])) {
                $rows[] = $found[$id];
            }
        }

        return self::rows(array_slice($rows, 0, Picks::max($field)));
    }

    /**
     * Entry rows as {vfb:entries} variables, escaped; count and total_results count what's
     * rendered.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private static function rows(array $rows): array
    {
        $out = [];
        $total = count($rows);
        foreach (array_values($rows) as $i => $row) {
            $clean = [];
            foreach ($row as $k => $v) {
                $clean[(string) $k] = match (true) {
                    $k === 'entry_date' => (int) $v,
                    $k === 'title' => FieldValues::braces(htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8', false)),
                    $k === 'permalink' => FieldValues::attr((string) $v),
                    default => is_string($v) || is_numeric($v) ? FieldValues::braces((string) $v) : '',
                };
            }
            $clean['count'] = $i + 1;
            $clean['total_results'] = $total;
            $out[] = $clean;
        }

        return $out;
    }

    // -- checking -----------------------------------------------------------------------------------

    /** Which nodes don't validate (structurally, or against the live build): the deepest node holding each error. */
    private function check(array $tree): void
    {
        $this->invalid = [];
        $this->pageProblem = null;
        $issues = (new TreeValidator($this->set, $this->maxDepth))->page($tree);
        if ($this->tokens !== null) {
            // B5.5: not asking about picked entries: picked() leaves out unavailable ones, in its one query.
            array_push($issues, ...(new TreeValidator($this->set, $this->maxDepth, $this->tokens, $this->content, false))->page($tree));
        }
        if ($issues === []) {
            return;
        }
        $nodes = [];
        foreach (PageTree::walk($tree) as $e) {
            $nodes[$e['pointer']] = true;
        }
        foreach ($issues as $issue) {
            if (SavePolicy::kind($issue->code) === SavePolicy::CONTENT) {
                // B5: a content problem (an empty required field, text over its maxLength, a
                // query limit out of range, a component in too narrow a column) can be saved
                // (SavePolicy); the node renders what it has. Only integrity problems hide it.
                continue;
            }
            $p = $issue->pointer;
            while ($p !== '' && ! isset($nodes[$p])) {
                $p = substr($p, 0, (int) strrpos($p, '/'));
            }
            if ($p === '') {
                $this->pageProblem ??= $issue->message;
                continue;
            }
            $this->invalid[$p] ??= $issue->message;
        }
    }

    // -- problems -----------------------------------------------------------------------------------

    private function describe(string $p): string
    {
        return $this->names->describe($this->tree, $p);
    }

    private function skip(string $name, string $why, ?string $id = null): string
    {
        $this->problem($name, $why);

        return $this->preview ? $this->notice($name, $why, 'problem', $id) : '';
    }

    private function problem(string $name, string $why): void
    {
        $this->problems[] = $name . ': ' . $why;
        $this->log($name . ' isn\'t shown: ' . $why);
    }

    private function log(string $message): void
    {
        if ($this->log !== null) {
            ($this->log)('Variflow Builder' . ($this->where === '' ? '' : ' (' . $this->where . ')') . ': ' . $message);
        }
    }

    /** What CP members see in preview, in place of something that isn't shown. */
    private function notice(string $name, string $why, string $kind = 'problem', ?string $id = null): string
    {
        return '<div class="vfb-notice vfb-notice--' . $kind . '"' . ($id === null ? '' : ' data-vfb-id="' . FieldValues::text($id) . '"') . ' role="note" style="margin: 0.5em 0; padding: 0.5em 0.75em; border: 2px dashed currentColor; font: 14px/1.4 system-ui, sans-serif;">'
            . '<strong>Variflow Builder:</strong> ' . FieldValues::text($name) . ($kind === 'problem' ? ' isn\'t shown on the site: ' : ': ') . FieldValues::text($why)
            . '</div>';
    }

    // -- outline helpers ----------------------------------------------------------------------------

    /** The text of a section's first heading (h1–h6), or "". */
    public static function heading(string $html): string
    {
        if (preg_match('#<h([1-6])\b[^>]*>(.*?)</h\1\s*>#is', $html, $m) !== 1) {
            return '';
        }

        return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($m[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    /** The id on a section's outermost element, or "". */
    public static function anchor(string $html): string
    {
        return preg_match('#^\s*<[a-z][a-z0-9-]*\b[^>]*?\sid\s*=\s*"([^"]+)"#i', $html, $m) === 1 ? $m[1] : '';
    }
}
