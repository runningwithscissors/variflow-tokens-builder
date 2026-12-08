<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Parts;

use BisonDigital\VariflowBuilder\Library\Json\LineMap;
use BisonDigital\VariflowBuilder\Library\Patterns\SavedPattern;
use BisonDigital\VariflowBuilder\Library\Patterns\SavedPatterns;

/**
 * Reads a site's parts from system/user/templates/<site_short_name>/_sections/ (a fixed folder,
 * not a template group, so EE never routes it):
 *
 *   <name>.section.json   + <name>.section.html      a section shell and its partial
 *   <name>.component.json + <name>.component.html    a component and its partial
 *   patterns/<name>.pattern.json                     a pattern (no partial)
 *   icons/<name>.svg                                 B7: a site icon ("icon": "<name>"), cleaned
 *                                                    by IconSanitizer
 *   groups.json                                      B7: the Library's group order, a list of names
 *   design.json                                      S1: design values without Tokens (DesignFile)
 *
 * Each schema is read strictly (Schema), then the structural rules across parts run: partials
 * present, inline fields marked in them, containers' children naming real components, and the
 * pattern and section trees (TreeValidator). Nothing here needs EE or Tokens; the live pass is
 * LiveChecker. Results are cached per site for the life of this object (one request in EE).
 *
 * B5: patterns saved in the editor (the database, through $saved) join the files' patterns, read by
 * the same Schema and checked by the same structural pass; each knows its source. A file pattern
 * and a saved one with the same name: the file wins, with a warning naming both.
 */
final class Loader
{
    public const FOLDER = '_sections';

    /** @var array<string, PartSet> */
    private array $cache = [];

    /**
     * @param string                                         $templates the templates base folder (system/user/templates)
     * @param (\Closure(string): iterable<SavedPattern>)|null $saved     a site's saved patterns, by site short name
     * @param string|null                                    $spacing   the token group for every component's Space above and below (Spacing), null for none
     */
    private readonly PartialSyntax $syntax;

    /**
     * Craft (BC1): $syntax is Twig (<name>.section.twig), and $folder gives a site's parts folder
     * when it isn't <templates>/<site>/_sections.
     *
     * @param (\Closure(string): string)|null $folder a site's parts folder, by site short name
     */
    public function __construct(private readonly string $templates, private readonly int $maxDepth = 3, private readonly ?\Closure $saved = null, private readonly ?string $spacing = null, ?PartialSyntax $syntax = null, private readonly ?\Closure $folder = null)
    {
        $this->syntax = $syntax ?? PartialSyntax::ee();
    }

    public function syntax(): PartialSyntax
    {
        return $this->syntax;
    }

    public function maxDepth(): int
    {
        return $this->maxDepth;
    }

    public function folder(string $site): string
    {
        return $this->folder !== null ? rtrim(($this->folder)($site), '/') : rtrim($this->templates, '/') . '/' . $site . '/' . self::FOLDER;
    }

    public function load(string $site): PartSet
    {
        return $this->cache[$site] ??= $this->read($site);
    }

    /** Forget the cache (the CP's Verify button re-reads). */
    public function reset(): void
    {
        $this->cache = [];
    }

    private function read(string $site): PartSet
    {
        $folder = $this->folder($site);
        if (! is_dir($folder)) {
            return new PartSet($site, $folder, false, notes: [sprintf('No parts folder for %s: %s doesn\'t exist. Nothing to verify.', $site, $folder)]);
        }

        $issues = [];
        $schemas = [];    // relative json path => kind
        $partials = [];   // relative html path => true
        $iconFiles = [];  // B7: icon name => relative path
        $groups = null;   // B7: groups.json's order
        foreach (self::scan($folder) as $rel) {
            if (preg_match('#^icons/([a-z0-9][a-z0-9-]*)\.svg$#', $rel, $m) === 1) {
                $iconFiles[$m[1]] = $rel;
            } elseif (str_starts_with($rel, 'icons/')) {
                $issues[] = Issue::warning('unknown_file', 'Not an icon: name icons icons/<name>.svg (lowercase letters, digits and hyphens), the name a part\'s "icon" uses. This file is ignored.', $rel);
            } elseif ($rel === self::DESIGN) {
                // S1: the design file, read by Library\Design\DesignFile when Tokens isn't installed.
            } elseif ($rel === self::GROUPS) {
                $groups = self::groups((string) file_get_contents($folder . '/' . $rel), $issues);
            } elseif (preg_match('#^[a-z0-9_]+\.(section|component)\.json$#', $rel, $m) === 1) {
                $schemas[$rel] = $m[1];
            } elseif (preg_match('#^patterns/[a-z0-9_]+\.pattern\.json$#', $rel) === 1) {
                $schemas[$rel] = Part::PATTERN;
            } elseif (preg_match('#^[a-z0-9_]+\.(section|component)\.' . preg_quote($this->syntax->ext, '#') . '$#', $rel) === 1) {
                $partials[$rel] = true;
            } elseif (preg_match('#^patterns/[a-z0-9_]+\.pattern\.' . preg_quote($this->syntax->ext, '#') . '$#', $rel) === 1) {
                $issues[] = Issue::warning('pattern_partial', 'Patterns have no partial: they\'re built from other parts. This file is ignored.', $rel);
            } elseif (basename($rel) !== 'index.html') {
                $issues[] = Issue::warning('unknown_file', 'Not a part: name schemas <name>.section.json, <name>.component.json or patterns/<name>.pattern.json (lowercase names); icons go in icons/<name>.svg. This file is ignored.', $rel);
            }
        }
        ksort($schemas, SORT_STRING);

        $parts = [];
        foreach ($schemas as $rel => $kind) {
            $partial = $kind === Part::PATTERN ? null : $this->syntax->partialFor(substr($rel, 0, -5));
            $hasPartial = $partial !== null && isset($partials[$partial]);
            unset($partials[(string) $partial]);
            [$part, $found] = Schema::read((string) file_get_contents($folder . '/' . $rel), $rel, $kind, $hasPartial ? $partial : null, $this->spacing);
            array_push($issues, ...$found);
            if ($partial !== null && ! $hasPartial) {
                $issues[] = Issue::error('partial_missing', sprintf('No partial: %s should sit beside it.', $partial), $rel, 1);
            }
            if ($part !== null && $hasPartial) {
                $html = (string) file_get_contents($folder . '/' . $partial);
                array_push($issues, ...self::partialIssues($part, $html, $this->syntax));
                $part->altFields = self::altFields($part, $html, $this->syntax);
            }
            if ($part !== null) {
                $parts[] = $part;
            }
        }
        array_push($parts, ...$this->savedPatterns($site, $parts, $issues));
        foreach (array_keys($partials) as $orphan) {
            $issues[] = Issue::warning('orphan_partial', sprintf('A partial with no schema: add %s, or remove it.', substr($orphan, 0, -5) . '.json'), $orphan);
        }

        $notes = [];
        $icons = self::icons($folder, $iconFiles, $issues, $notes);
        foreach ($parts as $part) {
            $issues = array_merge($issues, self::iconIssues($part, $icons));
        }

        $set = new PartSet($site, $folder, true, $parts, $issues, $notes, $icons, $groups);

        return $set->with($this->crossPart($set));
    }

    /** B7: the Library's group order. */
    public const GROUPS = 'groups.json';
    /** S1: the design values for a site without Variflow Tokens (Library\Design\DesignFile::FILE). */
    public const DESIGN = 'design.json';

    /**
     * B7: groups.json, a list of group names in the order the Library shows them (groups it doesn't
     * name follow, in the order parts first use them; "Other" is always last). Null when it isn't a
     * list of names (with a warning).
     *
     * @param list<Issue> $issues
     * @return list<string>|null
     */
    public static function groups(string $json, array &$issues): ?array
    {
        $data = json_decode($json, true);
        if (! is_array($data) || ! array_is_list($data)) {
            $issues[] = Issue::warning('bad_groups', 'groups.json is a list of Library group names in order (["Text", "Media"]). It\'s ignored.', self::GROUPS, LineMap::errorLine($json) ?? 1);

            return null;
        }
        $out = [];
        foreach ($data as $i => $name) {
            $clean = is_string($name) ? trim((string) preg_replace('/\s+/u', ' ', $name)) : '';
            if ($clean === '' || mb_strlen($clean) > Schema::GROUP_MAX) {
                $issues[] = Issue::warning('bad_groups', sprintf('groups.json item %d isn\'t a group name (text, at most %d characters). It\'s left out.', $i + 1, Schema::GROUP_MAX), self::GROUPS, LineMap::build($json)->nearest('/' . $i), '/' . $i);
                continue;
            }
            if (! in_array($clean, $out, true)) {
                $out[] = $clean;
            }
        }

        return $out;
    }

    /**
     * B7: the site's icons, cleaned. A refused file is a warning (icon_refused) and isn't used; a
     * cleaned one with something removed is a warning naming what (icon_cleaned); one named as a
     * Builder icon replaces it for parts, which is a note.
     *
     * @param array<string, string> $files name => relative path
     * @param list<Issue>           $issues
     * @param list<string>          $notes
     * @return array<string, SiteIcon>
     */
    private static function icons(string $folder, array $files, array &$issues, array &$notes): array
    {
        ksort($files, SORT_STRING);
        $out = [];
        foreach ($files as $name => $rel) {
            $path = $folder . '/' . $rel;
            $size = (int) @filesize($path);
            $svg = $size > IconSanitizer::MAX_BYTES ? str_repeat(' ', $size) : (string) file_get_contents($path);
            $clean = IconSanitizer::clean($svg);
            if ($clean['refused'] !== null) {
                $issues[] = Issue::warning('icon_refused', sprintf('Icon "%s" can\'t be used: %s Parts using it show Builder\'s fallback.', $name, rtrim($clean['refused'], '.') . '.'), $rel, 1);
                continue;
            }
            if ($clean['removed'] !== []) {
                $issues[] = Issue::warning('icon_cleaned', sprintf('Icon "%s" was cleaned for the editor; removed: %s. Edit the file to leave these out.', $name, implode('; ', $clean['removed'])), $rel, 1);
            }
            if (Icons::builtin($name)) {
                $notes[] = sprintf('icons/%s.svg replaces Builder\'s own "%s" icon for parts that use it.', $name, $name);
            }
            $out[$name] = new SiteIcon($name, $rel, (string) $clean['viewBox'], $clean['attrs'], (string) $clean['body'], $clean['removed'], $clean['keepColors']);
        }

        return $out;
    }

    /**
     * B7: an "icon" that's neither the site's (icons/<name>.svg) nor Builder's: icon_missing.
     *
     * @param array<string, SiteIcon> $icons
     * @return list<Issue>
     */
    public static function iconIssues(Part $part, array $icons): array
    {
        if ($part->icon === null || isset($icons[$part->icon]) || Icons::builtin($part->icon)) {
            return [];
        }
        $fallback = Icons::resolve(null, $part->name, $part->kind(), []);

        return [Issue::warning('icon_missing', sprintf('icon "%s" isn\'t one of Builder\'s and there\'s no icons/%s.svg; the editor shows the %s icon instead.', $part->icon, $part->icon, $fallback['name']), $part->file, $part->line('/icon'), '/icon')];
    }

    /**
     * The site's saved patterns that don't clash with a file pattern (the file wins, with a warning).
     *
     * @param list<Part>  $parts the files' parts
     * @param list<Issue> $issues
     * @return list<Pattern>
     */
    private function savedPatterns(string $site, array $parts, array &$issues): array
    {
        if ($this->saved === null) {
            return [];
        }
        $files = [];
        foreach ($parts as $p) {
            if ($p instanceof Pattern) {
                $files[$p->name] = $p->file;
            }
        }
        $out = [];
        try {
            foreach (($this->saved)($site) as $row) {
                if (isset($files[$row->name])) {
                    $issues[] = SavedPatterns::shadowed($row->name, $files[$row->name]);
                    continue;
                }
                [$pattern, $found] = SavedPatterns::read($row);
                array_push($issues, ...$found);
                if ($pattern !== null) {
                    $out[] = $pattern;
                }
            }
        } catch (\Throwable $e) {
            $issues[] = Issue::warning('saved_unreadable', 'Saved patterns couldn\'t be read: ' . $e->getMessage());
        }

        return $out;
    }

    /** @return list<Issue> */
    private function crossPart(PartSet $set): array
    {
        $issues = [];
        $seen = [];
        foreach ($set->parts as $part) {
            $key = $part->kind() . ':' . $part->name;
            if (isset($seen[$key])) {
                $issues[] = Issue::error('duplicate_name', sprintf('Another %s is also named "%s" (%s).', $part->kind(), $part->name, $seen[$key]), $part->file, $part->line('/name'), '/name');
            }
            $seen[$key] = $part->file;
        }
        foreach ($set->components() as $c) {
            foreach ((array) $c->accepts as $i => $name) {
                if ($name !== '*' && $set->component($name) === null) {
                    $issues[] = Issue::error('unknown_child', sprintf('%s accepts "%s", but there\'s no component by that name (%s.component.json).', $c->name, $name, $name), $c->file, $c->line("/children/accepts/{$i}"), "/children/accepts/{$i}");
                }
            }
        }
        $trees = new TreeValidator($set, $this->maxDepth);
        foreach ($set->sections() as $s) {
            array_push($issues, ...$trees->sectionTree($s));
        }
        foreach ($set->patterns() as $p) {
            array_push($issues, ...$trees->pattern($p));
        }

        return $issues;
    }

    /**
     * The partial marks each inline field (data-vfb-field="name"); a marker for a field that isn't
     * inline is a warning; a section or container without {vfb:content} has nowhere to put it.
     *
     * @return list<Issue>
     */
    /**
     * B6a: the image fields whose alt text the partial outputs.
     *
     * @return list<string>
     */
    public static function altFields(Part $part, string $html, ?PartialSyntax $syntax = null): array
    {
        $syntax ??= PartialSyntax::ee();
        $out = [];
        foreach ($part->fields as $field) {
            if ($field->type === 'image' && $syntax->usesAlt($html, $field->name)) {
                $out[] = $field->name;
            }
        }

        return $out;
    }

    public static function partialIssues(Part $part, string $html, ?PartialSyntax $syntax = null): array
    {
        $syntax ??= PartialSyntax::ee();
        $issues = [];
        $marked = [];
        if (preg_match_all('/data-vfb-field\s*=\s*(["\'])([^"\']*)\1/', $html, $m, PREG_OFFSET_CAPTURE) > 0) {
            foreach ($m[2] as [$name, $offset]) {
                $marked[$name] ??= substr_count($html, "\n", 0, $offset) + 1;
            }
        }
        foreach ($part->fields as $field) {
            if ($field->inline && ! isset($marked[$field->name])) {
                $issues[] = Issue::error('inline_unmarked', sprintf('%s is inline, so %s must mark its element with data-vfb-field="%s".', $field->name, (string) $part->partial, $field->name), $part->file, $part->line($field->pointer . '/inline'), $field->pointer . '/inline');
            }
        }
        foreach ($marked as $name => $line) {
            $field = $part->field($name);
            if ($field === null || ! $field->inline) {
                $issues[] = Issue::warning('marker_not_inline', sprintf('data-vfb-field="%s" marks %s, which %s.', $name, $name, $field === null ? 'isn\'t a field of ' . $part->name : 'isn\'t inline'), (string) $part->partial, $line);
            }
        }
        $holds = $part instanceof Section || ($part instanceof Component && $part->isContainer());
        if ($holds && ! $syntax->uses($html, 'vfb:content')) {
            $issues[] = Issue::warning('content_slot_missing', sprintf('%s holds content, but its partial has no {vfb:content} to put it in.', $part->name), (string) $part->partial, 1);
        }
        // M3: an element can't have an entrance and a hover preset at once (their transitions
        // clash), so a part with both controls places one of them itself.
        if (isset($part->controls[Control::ENTRANCE], $part->controls[Control::INTERACTION]) && ! $syntax->uses($html, 'vfb:enter') && ! $syntax->uses($html, 'vfb:interact')) {
            $issues[] = Issue::warning('motion_same_element', sprintf('%s offers an entrance and a hover preset, which would both go on one element ({vfb:attrs}\'s, or the first). An element can\'t have both: put {vfb:interact} (or {vfb:enter}) on another element. Until then the hover preset is left out when both are set.', $part->name), (string) $part->partial, 1);
        }

        return $issues;
    }

    /** Relative paths of files in the folder and its patterns/ and icons/ subfolders (dotfiles skipped). @return list<string> */
    private static function scan(string $folder): array
    {
        $out = [];
        foreach (scandir($folder) ?: [] as $name) {
            if ($name[0] === '.') {
                continue;
            }
            $path = $folder . '/' . $name;
            if (is_dir($path)) {
                if ($name !== 'patterns' && $name !== 'icons') {
                    $out[] = $name . '/';
                    continue;
                }
                foreach (scandir($path) ?: [] as $inner) {
                    if ($inner[0] !== '.' && is_file($path . '/' . $inner)) {
                        $out[] = $name . '/' . $inner;
                    } elseif ($inner[0] !== '.') {
                        $out[] = $name . '/' . $inner . '/';
                    }
                }
                continue;
            }
            $out[] = $name;
        }
        sort($out, SORT_STRING);

        return $out;
    }
}
