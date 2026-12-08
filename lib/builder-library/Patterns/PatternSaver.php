<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Patterns;

use BisonDigital\VariflowBuilder\Library\Page\LockRules;
use BisonDigital\VariflowBuilder\Library\Page\PageTree;
use BisonDigital\VariflowBuilder\Library\Parts\ContentLookup;
use BisonDigital\VariflowBuilder\Library\Parts\Issue;
use BisonDigital\VariflowBuilder\Library\Parts\Part;
use BisonDigital\VariflowBuilder\Library\Parts\PartSet;
use BisonDigital\VariflowBuilder\Library\Parts\Pattern;
use BisonDigital\VariflowBuilder\Library\Parts\Schema;
use BisonDigital\VariflowBuilder\Library\Parts\TreeValidator;
use BisonDigital\VariflowBuilder\Library\Tokens\TokenSource;

/**
 * Saving a pattern from the editor, or changing a saved one (B5). A saved pattern passes exactly
 * what a pattern file passes (the strict Schema, TreeValidator's structural pass and, with the
 * live build, its live pass: parts that exist, tokens only, fit and depth), plus:
 *
 *   - its name is free: no file pattern has it (the file would win), nor another saved one;
 *   - no HTML in its words: text fields hold plain text, rich text only what the editor's rich
 *     text makes (p, br, strong, em, a href, ul, ol, li), and nothing else anywhere.
 *
 * Field values are kept as they are, so a pattern can carry real copy.
 */
final class PatternSaver
{
    /** Rich text's tags (the editor's rich.js and the RTE's cut-down toolbar). */
    public const RICH_TAGS = ['p', 'br', 'strong', 'em', 'b', 'i', 'a', 'ul', 'ol', 'li'];

    public function __construct(
        private readonly PartSet $set,
        private readonly int $maxDepth = 3,
        private readonly ?TokenSource $tokens = null,
        private readonly ?ContentLookup $content = null,
    ) {
    }

    /**
     * What a selection on a page saves: one section ("section" root), or one or more items side by
     * side in one column, in order ("content" root). Ids and copy bookkeeping are stripped.
     *
     * @param array<string, mixed> $page
     * @param list<string>         $ids
     * @return array{root: string, tree: list<array<string, mixed>>, nodes: list<array<string, mixed>>, pointers: list<string>}
     */
    public static function fromSelection(array $page, array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids, 'is_string')));
        if ($ids === []) {
            throw new \InvalidArgumentException('Select a section, or items in a column, to save as a pattern.');
        }
        $found = [];
        foreach (PageTree::walk($page) as $e) {
            $id = $e['node']['id'] ?? null;
            if (is_string($id) && in_array($id, $ids, true)) {
                $found[$id] = $e;
            }
        }
        foreach ($ids as $id) {
            if (! isset($found[$id])) {
                throw new \InvalidArgumentException(sprintf('There\'s no %s on this page.', $id));
            }
        }
        $first = $found[$ids[0]];
        if ($first['kind'] === 'section') {
            if (count($ids) !== 1) {
                throw new \InvalidArgumentException('Save one section at a time as a section pattern.');
            }

            return ['root' => 'section', 'tree' => [Copies::clean($first['node'])], 'nodes' => [$first['node']], 'pointers' => [$first['pointer']]];
        }
        // Items: siblings in one column, side by side.
        $entries = array_map(fn (string $id) => $found[$id], $ids);
        $list = null;
        $indexes = [];
        foreach ($entries as $e) {
            if ($e['kind'] === 'section') {
                throw new \InvalidArgumentException('A pattern is one section, or items in one column: not both.');
            }
            $cut = (int) strrpos($e['pointer'], '/');
            $parent = substr($e['pointer'], 0, $cut);
            if (preg_match('#/columns/\d+$#', $parent) !== 1) {
                throw new \InvalidArgumentException('Only items in a column (not a container\'s children, nor a section\'s layouts) make a content pattern.');
            }
            if ($list !== null && $list !== $parent) {
                throw new \InvalidArgumentException('The items must be in the same column.');
            }
            $list = $parent;
            $indexes[] = (int) substr($e['pointer'], $cut + 1);
        }
        array_multisort($indexes, $entries);
        foreach ($indexes as $k => $i) {
            if ($k > 0 && $i !== $indexes[$k - 1] + 1) {
                throw new \InvalidArgumentException('The items must be next to each other in their column.');
            }
        }

        return [
            'root' => 'content',
            'tree' => array_map(fn (array $e) => Copies::clean($e['node']), $entries),
            'nodes' => array_map(fn (array $e) => $e['node'], $entries),
            'pointers' => array_map(fn (array $e) => $e['pointer'], $entries),
        ];
    }

    /** A name from a label: "Newsletter sign-up" → "newsletter_sign_up". */
    public static function slug(string $label): string
    {
        $s = strtolower((string) preg_replace('/[^A-Za-z0-9]+/', '_', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $label) ?: $label));
        $s = trim((string) preg_replace('/_+/', '_', $s), '_');
        if ($s !== '' && ! ctype_alpha($s[0])) {
            $s = 'p_' . $s;
        }

        return substr($s, 0, 64);
    }

    /**
     * Everything wrong with a saved pattern as it would be stored (errors block saving), and the
     * pattern as the site would see it (null when it doesn't read).
     *
     * @return array{issues: list<Issue>, pattern: Pattern|null}
     */
    public function check(SavedPattern $draft): array
    {
        $issues = [];
        foreach ($this->set->patterns() as $p) {
            if ($p->name !== $draft->name) {
                continue;
            }
            if ($p->source === Pattern::SOURCE_FILE) {
                $issues[] = Issue::error('name_taken_file', sprintf('The pattern file %s is already named "%s": pick another name (the file would win).', $p->file, $draft->name), null, null, '/name');
            } elseif (($p->saved['id'] ?? null) !== $draft->id) {
                $issues[] = Issue::error('name_taken', sprintf('Another saved pattern (%s) is already named "%s".', $p->label, $draft->name), null, null, '/name');
            }
        }
        if (strlen($draft->name) > 64) {
            $issues[] = Issue::error('name_long', 'A pattern\'s name is at most 64 characters.', null, null, '/name');
        }
        if ($draft->icon !== null && ! in_array($draft->icon, PatternIcons::NAMES, true)) {
            $issues[] = Issue::error('bad_icon', sprintf('"%s" isn\'t one of the editor\'s icons (%s).', $draft->icon, implode(', ', PatternIcons::NAMES)), null, null, '/icon');
        }
        if (mb_strlen($draft->label) > 100) {
            $issues[] = Issue::error('label_long', 'A pattern\'s label is at most 100 characters.', null, null, '/label');
        }
        [$pattern, $found] = SavedPatterns::read($draft);
        array_push($issues, ...$found);
        if ($pattern === null) {
            return ['issues' => $issues, 'pattern' => null];
        }
        array_push($issues, ...(new TreeValidator($this->set, $this->maxDepth))->pattern($pattern));
        if ($this->tokens !== null && ! self::hasErrors($issues)) {
            array_push($issues, ...(new TreeValidator($this->set, $this->maxDepth, $this->tokens, $this->content))->pattern($pattern));
        }
        array_push($issues, ...$this->html($pattern));

        return ['issues' => $issues, 'pattern' => $pattern];
    }

    /** @param list<Issue> $issues */
    public static function hasErrors(array $issues): bool
    {
        foreach ($issues as $i) {
            if ($i->isError()) {
                return true;
            }
        }

        return false;
    }

    /**
     * No HTML in a pattern's words: plain text fields hold no markup; rich text only its own tags
     * (and an <a> only an href).
     *
     * @return list<Issue>
     */
    public function html(Pattern $pattern): array
    {
        $out = [];
        foreach ($pattern->tree as $i => $node) {
            $this->htmlNode($node, "/tree/{$i}", $pattern->file, $out);
        }

        return $out;
    }

    /** @param list<Issue> $out */
    private function htmlNode(mixed $node, string $p, string $file, array &$out): void
    {
        if (! is_array($node)) {
            return;
        }
        $part = isset($node['section']) && is_string($node['section']) ? $this->set->section($node['section'])
            : (isset($node['type']) && is_string($node['type']) ? $this->set->component($node['type']) : null);
        if ($part !== null && is_array($node['fields'] ?? null)) {
            foreach ($node['fields'] as $name => $value) {
                $field = $part->field((string) $name);
                $problem = self::htmlProblem($field?->type ?? 'text', $value);
                if ($problem !== null) {
                    $out[] = Issue::error('html', sprintf('%s › %s: %s', $part->label, $field?->label ?? $name, $problem), $file, null, "{$p}/fields/{$name}");
                }
            }
        }
        foreach (['layouts', 'children'] as $key) {
            foreach ((array) ($node[$key] ?? []) as $j => $child) {
                $this->htmlNode($child, "{$p}/{$key}/{$j}", $file, $out);
            }
        }
        foreach ((array) ($node['columns'] ?? []) as $c => $items) {
            foreach ((array) $items as $k => $item) {
                $this->htmlNode($item, "{$p}/columns/{$c}/{$k}", $file, $out);
            }
        }
    }

    /** Why a field's value holds HTML it mustn't, or null. */
    public static function htmlProblem(string $type, mixed $value): ?string
    {
        $strings = is_string($value) ? [$value] : (is_array($value) ? array_filter(array_values($value), 'is_string') : []);
        if ($type !== 'richtext') {
            foreach ($strings as $s) {
                if (preg_match('/<\s*[a-z!\/?]/i', $s) === 1) {
                    return 'it holds HTML. Patterns store words, not markup: use a rich text field for formatting.';
                }
            }

            return null;
        }
        foreach ($strings as $s) {
            if (preg_match_all('/<\s*(\/?)\s*([a-z0-9!?-]+)([^>]*)>/i', $s, $m, PREG_SET_ORDER) === false) {
                continue;
            }
            foreach ($m as [, , $tag, $attrs]) {
                $tag = strtolower($tag);
                if (! in_array($tag, self::RICH_TAGS, true)) {
                    return sprintf('<%s> isn\'t rich text: only %s.', $tag, implode(', ', self::RICH_TAGS));
                }
                $attrs = trim(rtrim(trim($attrs), '/'));
                if ($attrs !== '' && ! ($tag === 'a' && preg_match('/^href\s*=\s*("[^"<>]*"|\'[^\'<>]*\')$/i', $attrs) === 1)) {
                    return sprintf('<%s> carries attributes (%s): rich text has none but a link\'s href.', $tag, $attrs);
                }
            }
        }

        return null;
    }

    /** A draft from what the editor posts (label, name, description, icon, lock, editable) and a selection's tree. @param array<string, mixed> $in */
    public static function draft(array $in, int $siteId, string $root, array $tree, ?SavedPattern $existing = null, int $member = 0, int $now = 0): SavedPattern
    {
        $label = trim((string) ($in['label'] ?? ''));
        $name = trim((string) ($in['name'] ?? ''));
        if ($name === '') {
            $name = self::slug($label);
        }
        $lock = (string) ($in['lock'] ?? 'open');
        $editable = $lock === Pattern::STRUCTURED ? array_values(array_filter((array) ($in['editable'] ?? []), fn ($v) => is_string($v) && preg_match(Schema::SLUG, $v) === 1)) : [];
        $icon = trim((string) ($in['icon'] ?? ''));

        return new SavedPattern(
            $existing?->id,
            $siteId,
            $name,
            $label,
            trim((string) ($in['description'] ?? '')),
            $icon === '' ? null : $icon,
            $root,
            $lock,
            $editable,
            $tree,
            $existing?->version ?? 1,
            $existing?->createdBy ?? $member,
            $existing?->createdAt ?? $now,
            $member,
            $now,
        );
    }

    /**
     * The appearance options a structured pattern could leave editable: those the tree's parts
     * offer, and "swap" (B10: copies may mirror a layout) when the tree has a layout of two or
     * more columns.
     *
     * @return list<string>
     */
    public function controls(array $tree): array
    {
        $out = [];
        $swap = false;
        $walk = function (mixed $node) use (&$walk, &$out, &$swap): void {
            if (! is_array($node)) {
                return;
            }
            if (is_array($node['columns'] ?? null) && count($node['columns']) >= 2) {
                $swap = true;
            }
            $part = isset($node['section']) && is_string($node['section']) ? $this->set->section($node['section'])
                : (isset($node['type']) && is_string($node['type']) ? $this->set->component($node['type']) : null);
            if ($part instanceof Part) {
                foreach ($part->controls as $c) {
                    $out[$c->name] = true;
                }
            }
            foreach (['layouts', 'children'] as $key) {
                foreach ((array) ($node[$key] ?? []) as $child) {
                    $walk($child);
                }
            }
            foreach ((array) ($node['columns'] ?? []) as $items) {
                foreach ((array) $items as $item) {
                    $walk($item);
                }
            }
        };
        foreach ($tree as $node) {
            $walk($node);
        }
        if ($swap) {
            $out[LockRules::SWAP] = true;
        }

        return array_keys($out);
    }
}
