<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Editor;

use BisonDigital\VariflowBuilder\Library\Page\FieldSettings;
use BisonDigital\VariflowBuilder\Library\Page\Ids;
use BisonDigital\VariflowBuilder\Library\Page\Limits;
use BisonDigital\VariflowBuilder\Library\Page\PageTree;
use BisonDigital\VariflowBuilder\Library\Page\Restrictions;
use BisonDigital\VariflowBuilder\Library\Parts\Component;
use BisonDigital\VariflowBuilder\Library\Parts\Field;
use BisonDigital\VariflowBuilder\Library\Parts\PartSet;
use BisonDigital\VariflowBuilder\Library\Parts\Pattern;
use BisonDigital\VariflowBuilder\Library\Parts\Section;

/**
 * New nodes for the editor's Insert endpoint, with their defaults and ids that are new on the
 * page:
 *
 *   section    a shell: its fields' defaults and its starting layouts (the shell's "tree", else
 *              one layout of its first allowed preset, "full" when it may)
 *   component  its fields' defaults; a container that must hold something and accepts one kind
 *              of component starts with that many of it ("Buttons" starts with a button)
 *   layout     a preset, with an empty list per column
 *   pattern    a section pattern's sections, or a content pattern's items: copies with "pattern",
 *              "patternVersion" and (B5) "patternSource" (and a section's "lock"), so lock rules and
 *              a later sync apply; file and saved patterns alike
 *
 * Appearance is left out: a part's defaults apply until an editor picks something. What the
 * field doesn't allow (shells, patterns, open sections; B7: components, layouts and patterns that
 * hold either, Restrictions; B9: what would break its per-page limits, Limits) is refused here
 * too, so the editor can't insert what a save would refuse, and a crafted request can't either.
 */
final class Inserter
{
    /** @param list<array{name: string, spans: list<int>}> $presets the grid's presets */
    public function __construct(private readonly PartSet $set, private readonly array $presets)
    {
    }

    /**
     * New nodes with ids that don't clash with $tree's: what $kind / $name makes.
     *
     * @return array{nodes: list<array<string, mixed>>, root: string} root "section" or "item"
     */
    public function insert(array $tree, string $kind, string $name, FieldSettings $settings): array
    {
        switch ($kind) {
            case 'section':
                $shell = $this->set->section($name) ?? throw new \InvalidArgumentException(sprintf('There\'s no section shell "%s".', $name));
                if (! $settings->allowsSection($name)) {
                    throw new \InvalidArgumentException(sprintf('This field doesn\'t allow %s sections.', $shell->label));
                }
                if (! $settings->openSections) {
                    throw new \InvalidArgumentException('This field adds sections from patterns only (its "Open sections" setting is off).');
                }
                $why = Restrictions::shellReason($settings, $shell, $this->presets, $this->labels());
                if ($why !== null) {
                    throw new \InvalidArgumentException($why);
                }

                return $this->limited($settings, $tree, ['nodes' => self::fresh($tree, [$this->section($shell, $settings)], true), 'root' => 'section']);
            case 'component':
                $part = $this->set->component($name) ?? throw new \InvalidArgumentException(sprintf('There\'s no component "%s".', $name));
                if (! $settings->allowsComponent($name)) {
                    throw new \InvalidArgumentException(sprintf('This field doesn\'t allow the %s component.', $part->label));
                }

                return $this->limited($settings, $tree, ['nodes' => self::fresh($tree, [$this->component($part, $settings)], false), 'root' => 'item']);
            case 'layout':
                $node = $this->layout($name);
                if ($settings->singleColumn()) {
                    throw new \InvalidArgumentException('This field\'s content stacks in one column: layouts can\'t be added.');
                }
                if (! $settings->allowsLayout($name, 1, count($node['columns']))) {
                    throw new \InvalidArgumentException(sprintf('This field doesn\'t allow the %s layout.', $this->labels()[$name] ?? $name));
                }

                return ['nodes' => self::fresh($tree, [$node], false), 'root' => 'item'];
            case 'pattern':
                $pattern = $this->pattern($name) ?? throw new \InvalidArgumentException(sprintf('There\'s no pattern "%s".', $name));
                $why = Restrictions::patternReason($settings, $pattern, $this->set, $this->labels()) ?? Limits::patternReason($settings, $pattern, $this->set);
                if ($why !== null) {
                    throw new \InvalidArgumentException(sprintf('The %s pattern can\'t be added here: %s', $pattern->label, lcfirst($why)));
                }
                if ($pattern->root === 'section') {
                    if (! $settings->allowsPattern($name)) {
                        throw new \InvalidArgumentException(sprintf('This field doesn\'t allow the %s pattern.', $pattern->label));
                    }

                    return $this->limited($settings, $tree, ['nodes' => self::fresh($tree, $this->sectionPattern($pattern), true), 'root' => 'section'], $pattern);
                }

                return $this->limited($settings, $tree, ['nodes' => self::fresh($tree, $this->contentPattern($pattern), false), 'root' => 'item'], $pattern);
        }
        throw new \InvalidArgumentException(sprintf('Insert a section, component, layout or pattern, not "%s".', $kind));
    }

    /**
     * B9: the insert, unless it would break the field's per-page limits (Limits::wouldExceed): then
     * why, as the 422 the endpoint answers.
     *
     * @param array{nodes: list<array<string, mixed>>, root: string} $out
     * @return array{nodes: list<array<string, mixed>>, root: string}
     */
    private function limited(FieldSettings $settings, array $tree, array $out, ?Pattern $pattern = null): array
    {
        $why = Limits::wouldExceed($settings, $tree, $out['nodes'], $out['root'], $this->set, $pattern !== null);
        if ($why !== null) {
            throw new \InvalidArgumentException($pattern === null ? $why : sprintf('The %s pattern can\'t be added here: %s', $pattern->label, lcfirst($why)));
        }

        return $out;
    }

    /** @return array<string, mixed> */
    public function section(Section $shell, ?FieldSettings $settings = null): array
    {
        $layouts = $shell->tree;
        if ($layouts === null || $layouts === []) {
            $allowed = $shell->presets ?? array_column($this->presets, 'name');
            $preset = in_array('full', $allowed, true) ? 'full' : ($allowed[0] ?? 'full');
            // B7: one the field allows too (single-column mode: a one-column preset).
            $restricted = $settings === null ? null : Restrictions::sectionPreset($settings, $shell, $this->presets);
            $layouts = [$this->layout(is_string($restricted) ? $restricted : $preset)];
        }
        $node = ['section' => $shell->name];
        $fields = self::defaults($shell->fields);
        if ($fields !== []) {
            $node['fields'] = $fields;
        }
        $node['layouts'] = self::withoutIds($layouts);

        return $node;
    }

    /** @return array<string, mixed> */
    public function component(Component $part, ?FieldSettings $settings = null): array
    {
        $node = ['type' => $part->name];
        $fields = self::defaults($part->fields);
        if ($fields !== []) {
            $node['fields'] = $fields;
        }
        if ($part->isContainer()) {
            $children = [];
            $only = $part->accepts !== null && count($part->accepts) === 1 && $part->accepts !== ['*'] ? $this->set->component($part->accepts[0]) : null;
            // B7: not a child the field doesn't allow (the container starts empty instead).
            if ($only !== null && ! $only->isContainer() && ($settings === null || $settings->allowsComponent($only->name))) {
                for ($i = 0; $i < $part->minChildren; $i++) {
                    $children[] = $this->component($only, $settings);
                }
            }
            $node['children'] = $children;
        }

        return $node;
    }

    /** @return array{preset: string, columns: list<list<mixed>>} */
    public function layout(string $preset): array
    {
        foreach ($this->presets as $p) {
            if ($p['name'] === $preset) {
                return ['preset' => $preset, 'columns' => array_fill(0, count($p['spans']), [])];
            }
        }
        throw new \InvalidArgumentException(sprintf('The grid has no layout preset "%s".', $preset));
    }

    /** @return list<array<string, mixed>> */
    public function sectionPattern(Pattern $pattern): array
    {
        $out = [];
        foreach ($pattern->tree as $section) {
            if (! is_array($section)) {
                continue;
            }
            $copy = self::withoutIds($section);
            unset($copy['pattern'], $copy['patternVersion'], $copy['patternSource'], $copy['detachedFrom'], $copy['lock']);
            $out[] = ['section' => $copy['section'] ?? null, 'pattern' => $pattern->name, 'patternVersion' => $pattern->version, 'patternSource' => $pattern->source, 'lock' => $pattern->lock] + $copy;
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    public function contentPattern(Pattern $pattern): array
    {
        $out = [];
        foreach ($pattern->tree as $item) {
            if (! is_array($item)) {
                continue;
            }
            $copy = self::withoutIds($item);
            if (PageTree::isComponent($copy)) {
                unset($copy['pattern'], $copy['patternVersion'], $copy['patternSource'], $copy['detachedFrom']);
                $copy = ['type' => $copy['type']] + $copy + ['pattern' => $pattern->name, 'patternVersion' => $pattern->version, 'patternSource' => $pattern->source];
            }
            $out[] = $copy;
        }

        return $out;
    }

    /**
     * Ids for new nodes that $tree doesn't have, continuing its numbering (Ids' scheme: s, l or c
     * and the next number on the page).
     *
     * @param list<array<string, mixed>> $nodes
     * @return list<array<string, mixed>>
     */
    public static function fresh(array $tree, array $nodes, bool $sections): array
    {
        $tree = ['v' => PageTree::VERSION, 'sections' => array_values(PageTree::sections($tree))];
        $base = count($tree['sections']);
        if ($sections) {
            array_push($tree['sections'], ...$nodes);
        } else {
            $tree['sections'][] = ['id' => 'vfb-new', 'section' => '', 'layouts' => [['id' => 'vfb-new-layout', 'preset' => '', 'columns' => [$nodes]]]];
        }
        $tree = Ids::assign($tree);

        return $sections ? array_slice($tree['sections'], $base) : $tree['sections'][$base]['layouts'][0]['columns'][0];
    }

    /** @param list<Field> $fields @return array<string, mixed> */
    private static function defaults(array $fields): array
    {
        $out = [];
        foreach ($fields as $f) {
            if ($f->default !== null && $f->default !== '') {
                $out[$f->name] = $f->default;
            }
        }

        return $out;
    }

    /** The grid's preset labels by name. @return array<string, string> */
    private function labels(): array
    {
        $out = [];
        foreach ($this->presets as $p) {
            $out[(string) $p['name']] = (string) ($p['label'] ?? $p['name']);
        }

        return $out;
    }

    private function pattern(string $name): ?Pattern
    {
        foreach ($this->set->patterns() as $p) {
            if ($p->name === $name) {
                return $p;
            }
        }

        return null;
    }

    private static function withoutIds(mixed $node): mixed
    {
        if (! is_array($node)) {
            return $node;
        }
        $out = [];
        foreach ($node as $k => $v) {
            if ($k !== 'id') {
                $out[$k] = self::withoutIds($v);
            }
        }

        return $out;
    }
}
