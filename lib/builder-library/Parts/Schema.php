<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Parts;

use BisonDigital\VariflowBuilder\Library\Json\LineMap;

/**
 * Reads one part schema strictly: every key known, every value the right type. Returns the typed
 * part, or null when it has errors (the issues say why, with lines). Cross-part rules (unique
 * names, container children, pattern trees) are PartSet's and TreeValidator's; checks against the
 * live token build are LiveChecker's.
 *
 * The format is documented in docs/PARTS.md; keep the two in step.
 */
final class Schema
{
    public const SLUG = '/^[a-z][a-z0-9_]*$/';
    /** M3: a motion preset's name, as Tokens has it (a slug: lowercase letters, digits, hyphens). */
    public const PRESET = '/^[a-z0-9][a-z0-9-]{0,39}$/';

    /** Keys every part has. `$comment` is allowed at the top level for the developer's notes. */
    private const COMMON = ['name', 'label', 'description', 'icon', 'version', '$comment', 'thumbnail'];
    private const COMMON_REQUIRED = ['name', 'label', 'description', 'version'];

    /** Field type => its own option keys. */
    public const FIELD_TYPES = [
        'text' => ['maxLength', 'placeholder'],
        'textarea' => ['maxLength', 'rows', 'placeholder'],
        'richtext' => ['toolbar'],
        'url' => ['placeholder'],
        'link' => [],
        'image' => ['directories'],
        'select' => ['options'],
        'toggle' => [],
        'number' => ['min', 'max', 'step'],
        // B5.5: hand-picked entries, rendered through {vfb:entries} as a query component's are.
        'entries' => ['channels', 'status', 'min', 'max', 'fields', 'hideHeadingWhenEmpty'],
    ];

    /** B5.5: the most entries an entries field's `max` allows. */
    public const ENTRIES_MAX = 50;

    /** Field types that can be edited in place on the canvas (B3). */
    public const INLINE_TYPES = ['text', 'textarea', 'richtext', 'link', 'image'];

    private const FIELD_KEYS = ['name', 'label', 'type', 'required', 'default', 'inline', 'instructions', 'showWhen'];

    /** B6a: field types a `showWhen` can name (their values are a short, known list). */
    public const SHOW_WHEN_TYPES = ['select', 'toggle'];

    public const TOOLBARS = ['minimal', 'basic', 'full'];

    public const CONTAINERS = ['default', 'wide', 'full'];

    public const LOCKS = [Pattern::LOCKED, Pattern::STRUCTURED, Pattern::OPEN];

    public const ROOTS = ['section', 'content'];

    public const ORDER_BY = ['date', 'title', 'edit_date', 'entry_id', 'random'];

    /** B7: the longest Library group label ("group"). */
    public const GROUP_MAX = 40;

    private IssueSink $sink;

    private function __construct(private readonly string $file, private readonly LineMap $lines, private readonly ?string $spacing = null)
    {
        $this->sink = new IssueSink($file, $lines);
    }

    /**
     * @param string      $file    relative to _sections ("hero.section.json")
     * @param string      $kind    Part::SECTION, COMPONENT or PATTERN
     * @param string|null $partial the partial's relative path when it exists
     * @return array{0: Part|null, 1: list<Issue>}
     */
    public static function read(string $json, string $file, string $kind, ?string $partial = null, ?string $spacing = null): array
    {
        $lines = LineMap::build($json);
        $reader = new self($file, $lines, $spacing);
        $data = json_decode($json, false, 512);
        if (json_last_error() !== JSON_ERROR_NONE) {
            // Read the message first: errorLine() parses again, which resets it.
            $message = json_last_error_msg();
            $line = LineMap::errorLine($json);

            return [null, [Issue::error('json_syntax', 'Not valid JSON: ' . $message . '.', $file, $line ?? 1)]];
        }
        if (! $data instanceof \stdClass) {
            return [null, [Issue::error('not_an_object', 'A part schema is a JSON object ({ … }).', $file, 1)]];
        }
        $part = $reader->part($data, $kind, $partial);

        return [$reader->sink->hasErrors() ? null : $part, $reader->sink->issues];
    }

    // -- the part ---------------------------------------------------------------------------------

    private function part(\stdClass $data, string $kind, ?string $partial): ?Part
    {
        $own = match ($kind) {
            Part::SECTION => ['fields', 'appearance', 'presets', 'content', 'tree', 'preview'],
            Part::COMPONENT => ['fields', 'appearance', 'children', 'minSpan', 'narrowLayout', 'query', 'preview', 'spacing', 'group'],
            default => ['lock', 'root', 'editable', 'tree', 'group'],
        };
        $required = $kind === Part::PATTERN ? array_merge(self::COMMON_REQUIRED, ['lock', 'root', 'tree']) : self::COMMON_REQUIRED;
        $this->keys($data, '', array_merge(self::COMMON, $own), $required, 'the ' . $kind);

        $name = $this->string($data, 'name', '');
        if ($name !== null) {
            $expected = self::baseName($this->file);
            if (preg_match(self::SLUG, $name) !== 1) {
                $this->sink->error('bad_name', '/name', sprintf('name "%s" must be a slug: lowercase letters, digits and underscores, starting with a letter.', $name));
            } elseif ($name !== $expected) {
                $this->sink->error('name_mismatch', '/name', sprintf('name is "%s" but the file is %s; they must match ("%s").', $name, basename($this->file), $expected));
            }
        }
        $label = $this->string($data, 'label', '', true);
        $description = $this->string($data, 'description', '');
        $icon = property_exists($data, 'icon') ? $this->string($data, 'icon', '') : null;
        if ($icon !== null && preg_match('/^[a-z0-9][a-z0-9-]*$/', $icon) !== 1) {
            $this->sink->error('bad_icon', '/icon', sprintf('icon "%s" must be an icon name: lowercase letters, digits and hyphens.', $icon));
        }
        $version = $this->int($data, 'version', '', 1);
        // B7: the Library group (components and patterns). Not "category": that's a query control.
        $group = $kind !== Part::SECTION && property_exists($data, 'group') ? $this->group($data->group) : null;
        // B9: the Library thumbnail, a reference to an image file (Thumbnails::FORMS).
        $thumbnail = null;
        if (property_exists($data, 'thumbnail')) {
            if (Thumbnails::valid($data->thumbnail)) {
                $thumbnail = Thumbnails::normalise($data->thumbnail);
            } else {
                $this->sink->error('bad_thumbnail', '/thumbnail', sprintf('"thumbnail" is an image file, as the image field takes one: %s.', Thumbnails::FORMS));
            }
        }

        $fields = $kind === Part::PATTERN ? [] : $this->fields($data);
        $controls = $kind === Part::PATTERN ? [] : $this->appearance($data, $kind);

        $common = [(string) $name, (string) $label, (string) $description, $icon, (int) $version, $this->file];
        // How the live canvas updates the part after an edit (B3): "swap" its section in place,
        // or "reload" the whole page (markup that page-level scripts set up, such as a slider).
        $preview = Part::PREVIEW_SWAP;
        if ($kind !== Part::PATTERN && property_exists($data, 'preview')) {
            $preview = $this->enum($data->preview, '/preview', [Part::PREVIEW_SWAP, Part::PREVIEW_RELOAD], 'preview') ?? Part::PREVIEW_SWAP;
        }
        if ($kind === Part::SECTION) {
            foreach ($fields as $f) {
                if ($f->type === 'entries') {
                    $this->sink->error('entries_on_section', $f->pointer . '/type', 'An entries field goes on a component, which loops over the entries with {vfb:entries}; a section shell holds layouts.');
                }
            }
            $presets = $this->presets($data);
            $content = 'open';
            if (property_exists($data, 'content')) {
                $content = $this->enum($data->content, '/content', ['open', 'fixed'], 'content') ?? 'open';
            }
            $tree = null;
            if (property_exists($data, 'tree')) {
                $tree = $this->list($data->tree, '/tree', 'tree', true);
            }
            if ($content === 'fixed' && $tree === null && ! property_exists($data, 'tree')) {
                $this->sink->error('missing_key', '', 'content is "fixed", so the section needs a "tree": the layouts it always has.');
            }

            $section = new Section(...[...$common, $partial, $fields, $controls, $this->lines, $presets, $content, $tree === null ? null : self::plain($tree)]);
            $section->preview = $preview;
            $section->thumbnail = $thumbnail;

            return $section;
        }
        if ($kind === Part::COMPONENT) {
            [$accepts, $min, $max] = $this->children($data);
            $minSpan = property_exists($data, 'minSpan') ? $this->int($data, 'minSpan', '', 1) : null;
            $narrow = $this->narrowLayout($data);
            $query = $this->query($data);
            if ($query !== null && $accepts !== null) {
                $this->sink->error('query_container', '/query', 'A query component can\'t also be a container: remove "children" or "query".');
            }
            // B5.5: one {vfb:entries} loop per component, so it's never ambiguous.
            $picks = array_values(array_filter($fields, fn (Field $f) => $f->type === 'entries'));
            foreach (array_slice($picks, 1) as $extra) {
                $this->sink->error('entries_twice', $extra->pointer . '/type', sprintf('A component has at most one entries field ({vfb:entries} loops over it); "%s" already is one.', $picks[0]->name));
            }
            if ($picks !== [] && $query !== null) {
                $this->sink->error('entries_query', $picks[0]->pointer . '/type', 'A component lists entries one way: hand-picked (an entries field) or by a "query", not both. {vfb:entries} loops over one of them.');
            }
            if ($picks !== [] && $accepts !== null) {
                $this->sink->error('entries_container', $picks[0]->pointer . '/type', 'A component with an entries field can\'t also be a container: remove "children" or the entries field.');
            }

            // Space above and below: every component gets them, from the site's spacing group,
            // unless it says "spacing": false or has its own control by that name.
            $spacing = true;
            if (property_exists($data, 'spacing')) {
                if (! is_bool($data->spacing)) {
                    $this->sink->error('bad_type', '/spacing', '"spacing" is true or false: false leaves out Space above and Space below.');
                } else {
                    $spacing = $data->spacing;
                }
            }
            if ($spacing && $this->spacing !== null) {
                foreach (Spacing::controls($this->spacing) as $name => $control) {
                    $controls[$name] ??= $control;
                }
            }

            $component = new Component(...[...$common, $partial, $fields, $controls, $this->lines, $accepts, $min, $max, $minSpan, $narrow, $query]);
            $component->preview = $preview;
            $component->group = $group;
            $component->thumbnail = $thumbnail;

            return $component;
        }

        $lock = property_exists($data, 'lock') ? $this->enum($data->lock, '/lock', self::LOCKS, 'lock') : null;
        $root = property_exists($data, 'root') ? $this->enum($data->root, '/root', self::ROOTS, 'root') : null;
        $editable = [];
        if (property_exists($data, 'editable')) {
            if ($lock !== null && $lock !== Pattern::STRUCTURED) {
                $this->sink->error('editable_not_structured', '/editable', sprintf('"editable" is only for structured patterns; this one is %s.', $lock));
            }
            $list = $this->list($data->editable, '/editable', 'editable');
            foreach ($list ?? [] as $i => $item) {
                if (! is_string($item) || preg_match(self::SLUG, $item) !== 1) {
                    $this->sink->error('bad_type', "/editable/{$i}", 'Each "editable" item is an appearance option\'s name ("look", "variant", "spacing", "entrance", "order", "swap" …).');
                } else {
                    $editable[] = $item;
                }
            }
        }
        $tree = property_exists($data, 'tree') ? $this->list($data->tree, '/tree', 'tree') : null;
        if ($tree === []) {
            $this->sink->error('empty_tree', '/tree', 'A pattern\'s tree can\'t be empty.');
        }

        $pattern = new Pattern((string) $name, (string) $label, (string) $description, $icon, (int) $version, $this->file, $this->lines, (string) $lock, (string) $root, $editable, self::plain($tree ?? []));
        $pattern->group = $group;
        $pattern->thumbnail = $thumbnail;

        return $pattern;
    }

    /** B7: a Library group label: text, at most GROUP_MAX characters (spaces trimmed), or null with an issue. */
    private function group(mixed $v): ?string
    {
        if (! is_string($v) || trim($v) === '') {
            $this->sink->error('bad_type', '/group', '"group" is the Library group it\'s listed under: a short label ("Media").');

            return null;
        }
        $v = trim((string) preg_replace('/\s+/u', ' ', $v));
        if (mb_strlen($v) > self::GROUP_MAX) {
            $this->sink->error('bad_value', '/group', sprintf('"group" is at most %d characters; "%s" is %d.', self::GROUP_MAX, $v, mb_strlen($v)));

            return null;
        }

        return $v;
    }

    // -- fields -----------------------------------------------------------------------------------

    /** @return list<Field> */
    private function fields(\stdClass $data): array
    {
        if (! property_exists($data, 'fields')) {
            return [];
        }
        $list = $this->list($data->fields, '/fields', 'fields');
        $out = [];
        $seen = [];
        foreach ($list ?? [] as $i => $raw) {
            $p = "/fields/{$i}";
            if (! $raw instanceof \stdClass) {
                $this->sink->error('bad_type', $p, 'Each field is an object: {"name": …, "label": …, "type": …}.');
                continue;
            }
            $type = property_exists($raw, 'type') && is_string($raw->type) ? $raw->type : null;
            $typeOk = $type !== null && isset(self::FIELD_TYPES[$type]);
            $this->keys($raw, $p, array_merge(self::FIELD_KEYS, $typeOk ? self::FIELD_TYPES[$type] : []), ['name', 'label', 'type'], 'a ' . ($typeOk ? $type . ' ' : '') . 'field');
            if ($type !== null && ! $typeOk) {
                $this->sink->error('bad_field_type', "{$p}/type", sprintf('Field type "%s" isn\'t one of: %s.%s', $type, implode(', ', array_keys(self::FIELD_TYPES)), self::styleHint($type)));
            } elseif (property_exists($raw, 'type') && $type === null) {
                $this->sink->error('bad_type', "{$p}/type", 'type must be a string.');
            }
            $name = $this->string($raw, 'name', $p);
            if ($name !== null) {
                if (preg_match(self::SLUG, $name) !== 1 || str_starts_with($name, 'vfb')) {
                    $this->sink->error('bad_name', "{$p}/name", sprintf('Field name "%s" must be a slug (lowercase letters, digits, underscores) and can\'t start with "vfb".', $name));
                } elseif (isset($seen[$name])) {
                    $this->sink->error('duplicate_field', "{$p}/name", sprintf('There\'s already a field named "%s" (line %d).', $name, (int) $this->lines->nearest($seen[$name])));
                } else {
                    $seen[$name] = "{$p}/name";
                }
            }
            $label = $this->string($raw, 'label', $p, true);
            $required = property_exists($raw, 'required') ? $this->bool($raw, 'required', $p) : false;
            $inline = property_exists($raw, 'inline') ? $this->bool($raw, 'inline', $p) : false;
            if ($inline && $typeOk && ! in_array($type, self::INLINE_TYPES, true)) {
                $this->sink->error('inline_type', "{$p}/inline", sprintf('A %s field can\'t be inline; only %s can.', $type, implode(', ', self::INLINE_TYPES)));
            }
            $instructions = property_exists($raw, 'instructions') ? (string) $this->string($raw, 'instructions', $p) : '';
            $options = $typeOk ? $this->fieldOptions($raw, $p, (string) $type) : [];
            $default = $typeOk ? $this->fieldDefault($raw, $p, (string) $type, $options) : null;
            $showWhen = property_exists($raw, 'showWhen') ? $this->showWhenShape($raw->showWhen, "{$p}/showWhen") : null;
            if ($name !== null && $typeOk) {
                $out[] = new Field($name, (string) $label, (string) $type, (bool) $required, $default, (bool) $inline, $instructions, $options, $p, $showWhen);
            }
        }
        $this->showWhenRules($out);

        return $out;
    }

    /**
     * B6a: a field's `showWhen`, read for its shape: {"field": <a sibling field's name>, "in":
     * [values…]} or {"field": …, "not": <a value, or a list>}. What it names is checked by
     * showWhenRules(), once every field is read.
     *
     * @return array{field: string, in?: list<string|bool>, not?: list<string|bool>}|null
     */
    private function showWhenShape(mixed $raw, string $p): ?array
    {
        $shape = '"showWhen" is {"field": <an earlier select or toggle field>, "in": [values…]} or {"field": …, "not": <a value or a list>}.';
        if (! $raw instanceof \stdClass) {
            $this->sink->error('bad_type', $p, $shape);

            return null;
        }
        $this->keys($raw, $p, ['field', 'in', 'not'], ['field'], 'showWhen');
        $field = $this->string($raw, 'field', $p);
        $hasIn = property_exists($raw, 'in');
        $hasNot = property_exists($raw, 'not');
        if ($hasIn === $hasNot) {
            $this->sink->error('bad_show_when', $p, '"showWhen" needs exactly one of "in" (show for these values) or "not" (show unless it\'s this value).');

            return null;
        }
        $key = $hasIn ? 'in' : 'not';
        $values = $raw->{$key};
        if (! is_array($values)) {
            if ($hasIn) {
                $this->sink->error('bad_type', "{$p}/in", '"in" is a list of values: ["wide", "full"].');

                return null;
            }
            $values = [$values];
        }
        if ($values === []) {
            $this->sink->error('bad_type', "{$p}/{$key}", sprintf('"%s" can\'t be empty.', $key));

            return null;
        }
        foreach ($values as $i => $v) {
            if (! is_string($v) && ! is_bool($v)) {
                $this->sink->error('bad_type', "{$p}/{$key}" . (is_array($raw->{$key}) ? "/{$i}" : ''), 'A showWhen value is a select option\'s value (a string) or a toggle\'s true or false.');

                return null;
            }
        }

        return $field === null ? null : ['field' => $field, $key => array_values($values)];
    }

    /**
     * B6a: what each `showWhen` names: a field of the same part, earlier in the list, of a type in
     * SHOW_WHEN_TYPES, with values it can have, and not itself shown conditionally (one level, so
     * there's no chain and no cycle).
     *
     * @param list<Field> $fields
     */
    private function showWhenRules(array $fields): void
    {
        $byName = [];
        foreach ($fields as $i => $f) {
            $byName[$f->name] = $i;
        }
        foreach ($fields as $i => $f) {
            if ($f->showWhen === null) {
                continue;
            }
            $p = $f->pointer . '/showWhen';
            $name = $f->showWhen['field'];
            $j = $byName[$name] ?? null;
            if ($name === $f->name) {
                $this->sink->error('show_when_field', "{$p}/field", sprintf('%s can\'t depend on itself.', $f->name));
                continue;
            }
            if ($j === null) {
                $this->sink->error('show_when_field', "{$p}/field", sprintf('There\'s no field "%s" in this part (it has %s).', $name, implode(', ', array_keys($byName))));
                continue;
            }
            $target = $fields[$j];
            if ($j > $i) {
                $this->sink->error('show_when_field', "{$p}/field", sprintf('"%s" comes after %s: a showWhen names an earlier field, so the inspector reads top down.', $name, $f->name));
                continue;
            }
            if (! in_array($target->type, self::SHOW_WHEN_TYPES, true)) {
                $this->sink->error('show_when_type', "{$p}/field", sprintf('"%s" is a %s field; showWhen names a select or a toggle.', $name, $target->type));
                continue;
            }
            if ($target->showWhen !== null) {
                $this->sink->error('show_when_chain', "{$p}/field", sprintf('"%s" is itself shown only when %s is set: showWhen goes one level deep (no chains).', $name, $target->showWhen['field']));
                continue;
            }
            $allowed = $target->type === 'toggle' ? [true, false] : array_column((array) ($target->options['options'] ?? []), 'value');
            $key = isset($f->showWhen['in']) ? 'in' : 'not';
            foreach ($f->showWhen[$key] as $k => $v) {
                if (! in_array($v, $allowed, true)) {
                    $this->sink->error('show_when_value', "{$p}/{$key}" . (count($f->showWhen[$key]) > 1 || $key === 'in' ? "/{$k}" : ''), sprintf('%s isn\'t a value of "%s" (%s).', json_encode($v), $name, implode(', ', array_map(fn ($a) => json_encode($a), $allowed))));
                }
            }
        }
    }

    /** @return array<string, mixed> */
    private function fieldOptions(\stdClass $raw, string $p, string $type): array
    {
        if ($type === 'entries') {
            return $this->entriesOptions($raw, $p);
        }
        $out = [];
        foreach (['maxLength', 'rows'] as $key) {
            if (property_exists($raw, $key)) {
                $out[$key] = $this->int($raw, $key, $p, 1);
            }
        }
        if (property_exists($raw, 'placeholder')) {
            $out['placeholder'] = $this->string($raw, 'placeholder', $p);
        }
        if (property_exists($raw, 'toolbar')) {
            $out['toolbar'] = $this->enum($raw->toolbar, "{$p}/toolbar", self::TOOLBARS, 'toolbar');
        }
        if (property_exists($raw, 'directories')) {
            $dirs = $raw->directories;
            if ($dirs === 'all') {
                $out['directories'] = 'all';
            } elseif (is_array($dirs) && $dirs !== []) {
                foreach ($dirs as $i => $d) {
                    if (! (is_int($d) && $d > 0) && ! (is_string($d) && trim($d) !== '')) {
                        $this->sink->error('bad_type', "{$p}/directories/{$i}", 'A directory is an upload directory\'s ID or name.');
                    }
                }
                $out['directories'] = $dirs;
            } else {
                $this->sink->error('bad_type', "{$p}/directories", '"directories" is "all" or a list of upload directory IDs or names.');
            }
        }
        if ($type === 'select') {
            if (! property_exists($raw, 'options')) {
                $this->sink->error('missing_key', $p, 'A select field needs "options": [{"value": …, "label": …}, …].');
            } else {
                $out['options'] = $this->selectOptions($raw->options, "{$p}/options");
            }
        }
        foreach (['min', 'max', 'step'] as $key) {
            if (property_exists($raw, $key)) {
                if (! is_int($raw->{$key}) && ! is_float($raw->{$key})) {
                    $this->sink->error('bad_type', "{$p}/{$key}", "{$key} must be a number.");
                } else {
                    $out[$key] = $raw->{$key};
                }
            }
        }
        if (isset($out['min'], $out['max']) && $out['min'] > $out['max']) {
            $this->sink->error('bad_range', "{$p}/max", sprintf('max (%s) is below min (%s).', $out['max'], $out['min']));
        }
        if (isset($out['step']) && $out['step'] <= 0) {
            $this->sink->error('bad_range', "{$p}/step", 'step must be above 0.');
        }

        return $out;
    }

    /**
     * B5.5: an entries field's own settings: channels (required, short names), status (default
     * ["open"]), min and max (whole numbers; max required, at most ENTRIES_MAX), fields (variable
     * name => custom field short name, as a query's) and hideHeadingWhenEmpty.
     *
     * @return array{channels: list<string>, status: list<string>, min: int, max: int, fields: array<string, string>, hideHeadingWhenEmpty: bool}
     */
    private function entriesOptions(\stdClass $raw, string $p): array
    {
        $channels = [];
        if (! property_exists($raw, 'channels')) {
            $this->sink->error('missing_key', $p, 'An entries field needs "channels": the channels editors pick from, by short name (["fh_journal"]).');
        } else {
            $list = $this->list($raw->channels, "{$p}/channels", 'channels');
            if ($list === []) {
                $this->sink->error('bad_type', "{$p}/channels", '"channels" can\'t be empty.');
            }
            foreach ($list ?? [] as $i => $ch) {
                is_string($ch) && preg_match('/^[a-z0-9_-]+$/i', $ch) === 1 ? $channels[] = $ch : $this->sink->error('bad_type', "{$p}/channels/{$i}", 'A channel is its short name.');
            }
        }
        $status = ['open'];
        if (property_exists($raw, 'status')) {
            $list = $this->list($raw->status, "{$p}/status", 'status');
            $status = [];
            foreach ($list ?? [] as $i => $s) {
                is_string($s) && trim($s) !== '' ? $status[] = $s : $this->sink->error('bad_type', "{$p}/status/{$i}", 'A status is its name ("open").');
            }
            if ($list === []) {
                $this->sink->error('bad_type', "{$p}/status", '"status" can\'t be empty.');
            }
        }
        $max = self::ENTRIES_MAX;
        if (! property_exists($raw, 'max')) {
            $this->sink->error('missing_key', $p, sprintf('An entries field needs "max": how many editors may pick (at most %d).', self::ENTRIES_MAX));
        } else {
            $max = (int) ($this->int($raw, 'max', $p, 1) ?? self::ENTRIES_MAX);
            if ($max > self::ENTRIES_MAX) {
                $this->sink->error('bad_range', "{$p}/max", sprintf('max can be at most %d.', self::ENTRIES_MAX));
            }
        }
        $min = property_exists($raw, 'min') ? (int) ($this->int($raw, 'min', $p, 0) ?? 0) : 0;
        if ($min > $max) {
            $this->sink->error('bad_range', "{$p}/min", sprintf('min (%d) is above max (%d).', $min, $max));
        }
        $fields = [];
        if (property_exists($raw, 'fields')) {
            if (! $raw->fields instanceof \stdClass) {
                $this->sink->error('bad_type', "{$p}/fields", '"fields" is an object: variable name => a custom field\'s short name ({"excerpt": "fh_lede"}).');
            } else {
                foreach (get_object_vars($raw->fields) as $name => $field) {
                    $fp = "{$p}/fields/" . LineMap::escape((string) $name);
                    if (preg_match(self::SLUG, (string) $name) !== 1 || str_starts_with((string) $name, 'vfb')) {
                        $this->sink->error('bad_name', $fp, sprintf('"%s" must be a slug that doesn\'t start with vfb: it\'s a variable in {vfb:entries}.', $name));
                    } elseif (in_array($name, Query::ENTRY_VARIABLES, true)) {
                        $this->sink->error('bad_name', $fp, sprintf('"%s" is already a {vfb:entries} variable (%s).', $name, implode(', ', Query::ENTRY_VARIABLES)));
                    } elseif (! is_string($field) || preg_match('/^[a-z0-9_-]+$/i', $field) !== 1) {
                        $this->sink->error('bad_type', $fp, 'Name a custom field by its short name ("fh_lede").');
                    } else {
                        $fields[(string) $name] = $field;
                    }
                }
            }
        }
        $hide = property_exists($raw, 'hideHeadingWhenEmpty') ? (bool) $this->bool($raw, 'hideHeadingWhenEmpty', $p) : false;

        return ['channels' => $channels, 'status' => $status, 'min' => $min, 'max' => $max, 'fields' => $fields, 'hideHeadingWhenEmpty' => $hide];
    }

    /** @return list<array{value: string, label: string}> */
    private function selectOptions(mixed $raw, string $p): array
    {
        if (! is_array($raw) || $raw === []) {
            $this->sink->error('bad_type', $p, '"options" is a non-empty list of {"value": …, "label": …}.');

            return [];
        }
        $out = [];
        $seen = [];
        foreach ($raw as $i => $o) {
            if (! $o instanceof \stdClass) {
                $this->sink->error('bad_type', "{$p}/{$i}", 'Each option is {"value": …, "label": …}.');
                continue;
            }
            $this->keys($o, "{$p}/{$i}", ['value', 'label'], ['value', 'label'], 'an option');
            $value = $this->string($o, 'value', "{$p}/{$i}");
            $label = $this->string($o, 'label', "{$p}/{$i}", true);
            if ($value === null) {
                continue;
            }
            if (($free = FreeValue::describe($value)) !== null) {
                $this->sink->error('free_value', "{$p}/{$i}/value", sprintf('Option value "%s" is %s. Parts style only with tokens: offer a token group as an appearance control instead.', $value, $free));
            }
            if (isset($seen[$value])) {
                $this->sink->error('duplicate_option', "{$p}/{$i}/value", sprintf('Option "%s" is listed twice.', $value));
            }
            $seen[$value] = true;
            $out[] = ['value' => $value, 'label' => (string) $label];
        }

        return $out;
    }

    /** @param array<string, mixed> $options */
    private function fieldDefault(\stdClass $raw, string $p, string $type, array $options): mixed
    {
        $empty = match ($type) {
            'toggle' => false,
            'link' => ['url' => '', 'label' => ''],
            'image', 'number' => null,
            'entries' => [],
            'select' => ($options['options'][0]['value'] ?? null),
            default => '',
        };
        if (! property_exists($raw, 'default')) {
            return $empty;
        }
        $v = $raw->default;
        $dp = "{$p}/default";
        $bad = fn (string $what) => $this->sink->error('bad_default', $dp, sprintf('A %s field\'s default must be %s.', $type, $what));
        switch ($type) {
            case 'text':
            case 'textarea':
            case 'richtext':
            case 'url':
                if (! is_string($v)) {
                    $bad('a string');

                    return $empty;
                }
                if (isset($options['maxLength']) && is_int($options['maxLength']) && mb_strlen($v) > $options['maxLength']) {
                    $this->sink->error('bad_default', $dp, sprintf('The default is %d characters; maxLength is %d.', mb_strlen($v), $options['maxLength']));
                }

                return $v;
            case 'link':
                if ($v === null) {
                    return $empty;
                }
                if (! $v instanceof \stdClass) {
                    $bad('{"url": …, "label": …} or null');

                    return $empty;
                }
                $this->keys($v, $dp, ['url', 'label'], [], 'a link');
                $url = property_exists($v, 'url') ? $v->url : '';
                $label = property_exists($v, 'label') ? $v->label : '';
                if (! is_string($url) || ! is_string($label)) {
                    $bad('{"url": "…", "label": "…"} (strings)');

                    return $empty;
                }

                return ['url' => $url, 'label' => $label];
            case 'image':
                if ($v !== null) {
                    $bad('null (editors pick the file)');
                }

                return null;
            case 'select':
                $values = array_column($options['options'] ?? [], 'value');
                if (! is_string($v) || ($values !== [] && ! in_array($v, $values, true))) {
                    $bad('one of the option values (' . implode(', ', $values) . ')');

                    return $empty;
                }

                return $v;
            case 'toggle':
                if (! is_bool($v)) {
                    $bad('true or false');

                    return $empty;
                }

                return $v;
            case 'entries':
                if ($v !== []) {
                    $bad('[] (editors pick the entries; IDs differ from site to site)');
                }

                return [];
            case 'number':
                if ($v === null) {
                    return null;
                }
                if (! is_int($v) && ! is_float($v)) {
                    $bad('a number or null');

                    return null;
                }
                if ((isset($options['min']) && $v < $options['min']) || (isset($options['max']) && $v > $options['max'])) {
                    $this->sink->error('bad_default', $dp, sprintf('The default %s is outside min/max.', $v));
                }

                return $v;
        }

        return $empty;
    }

    // -- appearance -------------------------------------------------------------------------------

    /** @return array<string, Control> */
    private function appearance(\stdClass $data, string $kind): array
    {
        if (! property_exists($data, 'appearance')) {
            return [];
        }
        $raw = $data->appearance;
        if (! $raw instanceof \stdClass) {
            $this->sink->error('bad_type', '/appearance', '"appearance" is an object: control name => its settings.');

            return [];
        }
        $out = [];
        foreach (get_object_vars($raw) as $name => $c) {
            $p = '/appearance/' . LineMap::escape((string) $name);
            $name = (string) $name;
            if (preg_match(self::SLUG, $name) !== 1) {
                $this->sink->error('bad_name', $p, sprintf('Control name "%s" must be a slug (lowercase letters, digits, underscores).', $name));
                continue;
            }
            if (! $c instanceof \stdClass) {
                $hint = is_string($c) && ($free = FreeValue::describe($c)) !== null ? sprintf(' "%s" is %s: parts style only with tokens.', $c, $free) : '';
                $this->sink->error(is_string($c) && FreeValue::describe($c) !== null ? 'free_value' : 'bad_type', $p, sprintf('Control "%s" is an object with its settings and a default.%s', $name, $hint));
                continue;
            }
            $control = match ($name) {
                'look' => $this->look($c, $p),
                'variant' => $this->variant($c, $p),
                'container' => $kind === Part::SECTION ? $this->container($c, $p) : $this->notOnComponent($p),
                // M3 (1.2.0): motion presets from the token file (Tokens 1.5, Integration API 7).
                'entrance' => $this->motion(Control::ENTRANCE, $c, $p),
                'interaction' => $kind === Part::COMPONENT ? $this->motion(Control::INTERACTION, $c, $p) : $this->motionMisplaced($p, '"interaction" is for components: a section has no hover state of its own. Give the components in it one.'),
                'stagger' => $kind === Part::SECTION || self::holdsItems($data) ? $this->stagger($c, $p) : $this->motionMisplaced($p, '"stagger" is for sections, containers (components with "children") and listings (a "query" or an entries field): it plays their items\' entrances one after another.'),
                default => $this->tokenControl($name, $c, $p),
            };
            if ($control !== null) {
                $out[$name] = $control;
            }
        }

        return $out;
    }

    private function look(\stdClass $c, string $p): ?Control
    {
        $this->keys($c, $p, ['label', 'schemes', 'default'], ['default'], 'look');
        $schemes = null;
        if (property_exists($c, 'schemes') && $c->schemes !== 'all') {
            $list = $this->list($c->schemes, "{$p}/schemes", 'schemes');
            if ($list === []) {
                $this->sink->error('bad_type', "{$p}/schemes", '"schemes" is "all" or a non-empty list of scheme names.');
            }
            $schemes = [];
            foreach ($list ?? [] as $i => $s) {
                if (! is_string($s) || preg_match('/^[a-z0-9][a-z0-9_-]*$/i', $s) !== 1) {
                    $this->sink->error('bad_type', "{$p}/schemes/{$i}", 'A scheme is its name ("dark"), without "scheme:".');
                } else {
                    $schemes[] = $s;
                }
            }
        }
        $default = $this->string($c, 'default', $p);
        if ($default !== null) {
            if (str_starts_with($default, 'scheme:')) {
                $this->sink->error('bad_default', "{$p}/default", sprintf('Name the scheme without "scheme:": "%s".', substr($default, 7)));
            } elseif ($default !== 'inherit' && $schemes !== null && ! in_array($default, $schemes, true)) {
                $this->sink->error('bad_default', "{$p}/default", sprintf('The default "%s" isn\'t one of the schemes offered (%s).', $default, implode(', ', $schemes)));
            } elseif (($free = FreeValue::describe($default)) !== null) {
                $this->sink->error('free_value', "{$p}/default", sprintf('"%s" is %s. A look is a scheme name, or "inherit".', $default, $free));
            }
        }
        $label = property_exists($c, 'label') ? (string) $this->string($c, 'label', $p, true) : 'Look';

        return $default === null ? null : new Control('look', Control::LOOK, $label, $default, $p, schemes: $schemes);
    }

    private function variant(\stdClass $c, string $p): ?Control
    {
        $this->keys($c, $p, ['label', 'group', 'default'], ['group', 'default'], 'variant');
        $group = $this->string($c, 'group', $p);
        $default = $this->string($c, 'default', $p);
        if ($group !== null && preg_match('/^(component\.)?[a-z0-9][a-z0-9_-]*$/i', $group) !== 1) {
            $this->sink->error('bad_group', "{$p}/group", sprintf('"%s" isn\'t a component variant group: write "component.button" or "button".', $group));
        }
        $label = property_exists($c, 'label') ? (string) $this->string($c, 'label', $p, true) : 'Style';
        if ($group === null || $default === null) {
            return null;
        }
        $control = new Control('variant', Control::VARIANT, $label, $default, $p, group: $group);
        if (! str_starts_with($default, $control->variantKey() . ':')) {
            $this->sink->error('bad_default', "{$p}/default", sprintf('The default is a reference to one of %s\'s variants, such as "%s:%s".', $control->variantGroup(), $control->variantKey(), 'primary'));
        }

        return $control;
    }

    private function container(\stdClass $c, string $p): ?Control
    {
        $this->keys($c, $p, ['label', 'allowed', 'default'], ['default'], 'container');
        $allowed = self::CONTAINERS;
        if (property_exists($c, 'allowed')) {
            $list = $this->list($c->allowed, "{$p}/allowed", 'allowed');
            $allowed = [];
            foreach ($list ?? [] as $i => $w) {
                if (! is_string($w) || ! in_array($w, self::CONTAINERS, true)) {
                    $this->sink->error('bad_value', "{$p}/allowed/{$i}", 'A container width is "default", "wide" or "full" (the grid\'s containers).' . (is_string($w) && ($free = FreeValue::describe($w)) !== null ? " \"{$w}\" is {$free}." : ''));
                } else {
                    $allowed[] = $w;
                }
            }
            if ($list === []) {
                $this->sink->error('bad_type', "{$p}/allowed", '"allowed" can\'t be empty.');
            }
        }
        $default = $this->string($c, 'default', $p);
        if ($default !== null && ! in_array($default, $allowed, true)) {
            $this->sink->error('bad_default', "{$p}/default", sprintf('The default "%s" isn\'t one of: %s.', $default, implode(', ', $allowed)));
        }
        $label = property_exists($c, 'label') ? (string) $this->string($c, 'label', $p, true) : 'Width';

        return $default === null ? null : new Control('container', Control::CONTAINER, $label, $default, $p, allowed: array_values(array_unique($allowed)));
    }

    /**
     * M3: an entrance or interaction control, {"allowed": "all" | [names], "default": "none" | a
     * name}. Names are the token file's preset names, without "motion:". Whether they exist (and
     * are of the right kind) is the live pass's (LiveChecker).
     */
    private function motion(string $kind, \stdClass $c, string $p): ?Control
    {
        $this->keys($c, $p, ['label', 'allowed', 'default'], [], $kind);
        $motions = null;
        if (property_exists($c, 'allowed') && $c->allowed !== 'all') {
            $list = $this->list($c->allowed, "{$p}/allowed", 'allowed');
            if ($list === []) {
                $this->sink->error('bad_type', "{$p}/allowed", '"allowed" is "all" or a non-empty list of motion preset names.');
            }
            $motions = [];
            foreach ($list ?? [] as $i => $name) {
                if (! is_string($name) || preg_match(self::PRESET, $name) !== 1) {
                    $this->sink->error('bad_type', "{$p}/allowed/{$i}", 'A motion preset is its name in the token file ("rise"), without "motion:".');
                } elseif (in_array($name, $motions, true)) {
                    $this->sink->error('bad_value', "{$p}/allowed/{$i}", sprintf('"%s" is listed twice.', $name));
                } else {
                    $motions[] = $name;
                }
            }
        }
        $default = property_exists($c, 'default') ? $this->string($c, 'default', $p) : Control::NONE;
        if ($default !== null && $default !== Control::NONE) {
            if (str_starts_with($default, 'motion:')) {
                $this->sink->error('bad_default', "{$p}/default", sprintf('Name the preset without "motion:": "%s".', substr($default, 7)));
                $default = null;
            } elseif (preg_match(self::PRESET, $default) !== 1) {
                $this->sink->error('bad_default', "{$p}/default", sprintf('The default "%s" isn\'t a motion preset\'s name: write one ("rise") or "none".', $default));
                $default = null;
            } elseif ($motions !== null && ! in_array($default, $motions, true)) {
                $this->sink->error('bad_default', "{$p}/default", sprintf('The default "%s" isn\'t one of the presets offered (%s).', $default, implode(', ', $motions)));
            }
        }
        $label = property_exists($c, 'label') ? (string) $this->string($c, 'label', $p, true) : ($kind === Control::ENTRANCE ? 'Entrance' : 'Hover');

        return $default === null ? null : new Control($kind, $kind, $label, $default, $p, motions: $motions);
    }

    /** M3: {"default": false | true}: the items' entrances play one after another. */
    private function stagger(\stdClass $c, string $p): ?Control
    {
        $this->keys($c, $p, ['label', 'default'], [], 'stagger');
        $default = property_exists($c, 'default') ? $this->bool($c, 'default', $p) : false;
        $label = property_exists($c, 'label') ? (string) $this->string($c, 'label', $p, true) : 'Stagger';

        return $default === null ? null : new Control(Control::STAGGER, Control::STAGGER, $label, $default ? 'y' : '', $p);
    }

    private function motionMisplaced(string $p, string $message): ?Control
    {
        $this->sink->error('motion_misplaced', $p, $message);

        return null;
    }

    /** A component that holds items: children, a query, or an entries field (M3: stagger). */
    private static function holdsItems(\stdClass $data): bool
    {
        if ((property_exists($data, 'children') && $data->children !== false && $data->children !== null) || property_exists($data, 'query')) {
            return true;
        }
        foreach (is_array($data->fields ?? null) ? $data->fields : [] as $f) {
            if ($f instanceof \stdClass && ($f->type ?? null) === 'entries') {
                return true;
            }
        }

        return false;
    }

    private function notOnComponent(string $p): ?Control
    {
        $this->sink->error('container_on_component', $p, '"container" is for sections only: a component takes its column\'s width.');

        return null;
    }

    private function tokenControl(string $name, \stdClass $c, string $p): ?Control
    {
        $this->keys($c, $p, ['label', 'group', 'type', 'default'], ['group', 'default'], "the {$name} control");
        $groups = $this->tokenGroups($c, $p);
        $group = $groups[0] ?? null;
        $type = property_exists($c, 'type') ? $this->string($c, 'type', $p) : ($name === 'spacing' ? 'dimension' : null);
        $default = $this->string($c, 'default', $p);
        if ($default !== null) {
            if (($free = FreeValue::describe($default)) !== null) {
                $this->sink->error('free_value', "{$p}/default", sprintf('The default "%s" is %s. Parts style only with tokens: the default is a token in %s, such as "%s.md".', $default, $free, (string) $group, (string) $group));
            }
        }
        if ($type !== null && preg_match('/^[a-zA-Z]+$/', $type) !== 1) {
            $this->sink->error('bad_type', "{$p}/type", sprintf('"%s" isn\'t a token type (dimension, color, …).', $type));
        }
        $label = property_exists($c, 'label') ? (string) $this->string($c, 'label', $p, true) : ucfirst(str_replace('_', ' ', $name));

        return $group === null || $default === null ? null : new Control($name, Control::TOKEN, $label, $default, $p, group: $group, type: $type, groups: count($groups) > 1 ? $groups : []);
    }

    /**
     * A token control's `group`: one token group path, or a list of them (an accent from the
     * action colours and the palette: ["color.action", "color.fern"]). Null when there's none
     * usable.
     *
     * @return list<string>|null
     */
    private function tokenGroups(\stdClass $c, string $p): ?array
    {
        if (! property_exists($c, 'group')) {
            return null;
        }
        $raw = $c->group;
        $list = is_array($raw) ? $raw : [$raw];
        if (! is_string($raw) && (! is_array($raw) || $raw === [])) {
            $this->sink->error('bad_type', "{$p}/group", 'group is a token group path ("space") or a list of them (["color.action", "color.feedback"]).');

            return null;
        }
        $out = [];
        foreach ($list as $i => $group) {
            $at = is_array($raw) ? "{$p}/group/{$i}" : "{$p}/group";
            if (! is_string($group)) {
                $this->sink->error('bad_type', $at, 'Each group is a token group path, as a string ("color.action").');
            } elseif (preg_match('/^[a-z0-9][a-z0-9_-]*(\.[a-z0-9_-]+)*$/i', $group) !== 1) {
                $this->sink->error('bad_group', $at, sprintf('"%s" isn\'t a token group path ("space", "space.section").', $group));
            } elseif (in_array($group, $out, true)) {
                $this->sink->error('bad_group', $at, sprintf('"%s" is listed twice.', $group));
            } else {
                foreach ($out as $other) {
                    if (str_starts_with($group . '.', $other . '.') || str_starts_with($other . '.', $group . '.')) {
                        $this->sink->error('bad_group', $at, sprintf('"%s" and "%s" overlap: list one of them.', $other, $group));
                        continue 2;
                    }
                }
                $out[] = $group;
            }
        }

        return $out === [] ? null : $out;
    }

    // -- sections ---------------------------------------------------------------------------------

    /** @return list<string>|null */
    private function presets(\stdClass $data): ?array
    {
        if (! property_exists($data, 'presets') || $data->presets === 'all') {
            return null;
        }
        $list = $this->list($data->presets, '/presets', 'presets');
        if ($list === []) {
            $this->sink->error('bad_type', '/presets', '"presets" is "all" or a non-empty list of layout preset names.');
        }
        $out = [];
        foreach ($list ?? [] as $i => $name) {
            if (! is_string($name) || trim($name) === '') {
                $this->sink->error('bad_type', "/presets/{$i}", 'A preset is its name, as the token file has it ("8/4", "3-across").');
            } elseif (in_array($name, $out, true)) {
                $this->sink->error('duplicate_preset', "/presets/{$i}", sprintf('Preset "%s" is listed twice.', $name));
            } else {
                $out[] = $name;
            }
        }

        return $out;
    }

    // -- components -------------------------------------------------------------------------------

    /** @return array{0: list<string>|null, 1: int, 2: int|null} */
    private function children(\stdClass $data): array
    {
        if (! property_exists($data, 'children') || $data->children === false) {
            return [null, 0, null];
        }
        $c = $data->children;
        if (! $c instanceof \stdClass) {
            $this->sink->error('bad_type', '/children', '"children" is {"accepts": [component names] or "all", "min": …, "max": …}, or false.');

            return [null, 0, null];
        }
        $this->keys($c, '/children', ['accepts', 'min', 'max'], ['accepts'], 'children');
        $accepts = [];
        if (property_exists($c, 'accepts')) {
            if ($c->accepts === 'all') {
                $accepts = ['*'];
            } else {
                $list = $this->list($c->accepts, '/children/accepts', 'accepts');
                if ($list === []) {
                    $this->sink->error('bad_type', '/children/accepts', '"accepts" is "all" or a non-empty list of component names.');
                }
                foreach ($list ?? [] as $i => $name) {
                    if (! is_string($name) || preg_match(self::SLUG, $name) !== 1) {
                        $this->sink->error('bad_type', "/children/accepts/{$i}", 'Each item is a component\'s name.');
                    } else {
                        $accepts[] = $name;
                    }
                }
            }
        }
        $min = property_exists($c, 'min') ? (int) $this->int($c, 'min', '/children', 0) : 0;
        $max = property_exists($c, 'max') ? $this->int($c, 'max', '/children', 1) : null;
        if ($max !== null && $max < $min) {
            $this->sink->error('bad_range', '/children/max', sprintf('max (%d) is below min (%d).', $max, $min));
        }

        return [$accepts, $min, $max];
    }

    /** @return array{below: int, name: string, label: string}|null */
    private function narrowLayout(\stdClass $data): ?array
    {
        if (! property_exists($data, 'narrowLayout')) {
            return null;
        }
        $n = $data->narrowLayout;
        if (! $n instanceof \stdClass) {
            $this->sink->error('bad_type', '/narrowLayout', '"narrowLayout" is {"below": columns, "name": …, "label": …}.');

            return null;
        }
        $this->keys($n, '/narrowLayout', ['below', 'name', 'label'], ['below', 'name', 'label'], 'narrowLayout');
        $below = $this->int($n, 'below', '/narrowLayout', 2);
        $name = $this->string($n, 'name', '/narrowLayout');
        $label = $this->string($n, 'label', '/narrowLayout', true);
        if ($name !== null && preg_match(self::SLUG, $name) !== 1) {
            $this->sink->error('bad_name', '/narrowLayout/name', sprintf('"%s" must be a slug; the partial gets it as {vfb:narrow}.', $name));
        }

        return $below === null || $name === null || $label === null ? null : ['below' => $below, 'name' => $name, 'label' => $label];
    }

    private function query(\stdClass $data): ?Query
    {
        if (! property_exists($data, 'query')) {
            return null;
        }
        $q = $data->query;
        $p = '/query';
        if (! $q instanceof \stdClass) {
            $this->sink->error('bad_type', $p, '"query" is an object: channels, status, orderBy, sort, limit, maxLimit, controls, fields, hideHeadingWhenEmpty.');

            return null;
        }
        $this->keys($q, $p, ['channels', 'status', 'orderBy', 'sort', 'limit', 'maxLimit', 'controls', 'fields', 'hideHeadingWhenEmpty'], ['channels', 'limit', 'maxLimit'], 'query');
        $channels = [];
        if (property_exists($q, 'channels')) {
            $list = $this->list($q->channels, "{$p}/channels", 'channels');
            if ($list === []) {
                $this->sink->error('bad_type', "{$p}/channels", '"channels" can\'t be empty.');
            }
            foreach ($list ?? [] as $i => $ch) {
                is_string($ch) && preg_match('/^[a-z0-9_-]+$/i', $ch) === 1 ? $channels[] = $ch : $this->sink->error('bad_type', "{$p}/channels/{$i}", 'A channel is its short name.');
            }
        }
        $status = ['open'];
        if (property_exists($q, 'status')) {
            $list = $this->list($q->status, "{$p}/status", 'status');
            $status = [];
            foreach ($list ?? [] as $i => $s) {
                is_string($s) && trim($s) !== '' ? $status[] = $s : $this->sink->error('bad_type', "{$p}/status/{$i}", 'A status is its name ("open").');
            }
            if ($list === []) {
                $this->sink->error('bad_type', "{$p}/status", '"status" can\'t be empty.');
            }
        }
        $orderBy = property_exists($q, 'orderBy') ? ($this->enum($q->orderBy, "{$p}/orderBy", self::ORDER_BY, 'orderBy') ?? 'date') : 'date';
        $sort = property_exists($q, 'sort') ? ($this->enum($q->sort, "{$p}/sort", ['asc', 'desc'], 'sort') ?? 'desc') : 'desc';
        $limit = (int) ($this->int($q, 'limit', $p, 1) ?? 1);
        $max = (int) ($this->int($q, 'maxLimit', $p, 1) ?? 1);
        if ($max > 100) {
            $this->sink->error('bad_range', "{$p}/maxLimit", 'maxLimit can be at most 100.');
        }
        if ($limit > $max) {
            $this->sink->error('bad_range', "{$p}/limit", sprintf('limit (%d) is above maxLimit (%d).', $limit, $max));
        }
        $controls = [];
        if (property_exists($q, 'controls')) {
            if (! $q->controls instanceof \stdClass) {
                $this->sink->error('bad_type', "{$p}/controls", '"controls" is an object: name => {"type": "category" or "limit", …}.');
            } else {
                $limits = 0;
                foreach (get_object_vars($q->controls) as $name => $c) {
                    $cp = "{$p}/controls/" . LineMap::escape((string) $name);
                    if (preg_match(self::SLUG, (string) $name) !== 1) {
                        $this->sink->error('bad_name', $cp, sprintf('Control name "%s" must be a slug.', $name));
                        continue;
                    }
                    if (! $c instanceof \stdClass) {
                        $this->sink->error('bad_type', $cp, 'A query control is {"type": "category" or "limit", "label": …}.');
                        continue;
                    }
                    $type = property_exists($c, 'type') && is_string($c->type) ? $c->type : null;
                    if ($type === 'category') {
                        $this->keys($c, $cp, ['type', 'label', 'group', 'multiple'], ['type', 'label', 'group'], 'a category control');
                        $group = property_exists($c, 'group') ? $c->group : null;
                        if (! (is_int($group) && $group > 0) && ! (is_string($group) && trim($group) !== '')) {
                            $this->sink->error('bad_type', "{$cp}/group", 'group is a category group\'s ID or name.');
                        }
                        $multiple = property_exists($c, 'multiple') ? (bool) $this->bool($c, 'multiple', $cp) : false;
                        $controls[(string) $name] = ['type' => 'category', 'label' => (string) $this->string($c, 'label', $cp, true), 'group' => $group, 'multiple' => $multiple, 'pointer' => $cp];
                    } elseif ($type === 'limit') {
                        $this->keys($c, $cp, ['type', 'label'], ['type', 'label'], 'a limit control');
                        if (++$limits > 1) {
                            $this->sink->error('duplicate_control', $cp, 'Only one limit control: editors pick up to maxLimit.');
                        }
                        $controls[(string) $name] = ['type' => 'limit', 'label' => (string) $this->string($c, 'label', $cp, true), 'pointer' => $cp];
                    } else {
                        $this->sink->error('bad_value', property_exists($c, 'type') ? "{$cp}/type" : $cp, 'A query control\'s type is "category" (a category group to filter by) or "limit" (how many, up to maxLimit).');
                    }
                }
            }
        }
        $hide = property_exists($q, 'hideHeadingWhenEmpty') ? (bool) $this->bool($q, 'hideHeadingWhenEmpty', $p) : false;
        $fields = [];
        if (property_exists($q, 'fields')) {
            if (! $q->fields instanceof \stdClass) {
                $this->sink->error('bad_type', "{$p}/fields", '"fields" is an object: variable name => a custom field\'s short name ({"excerpt": "fh_lede"}).');
            } else {
                foreach (get_object_vars($q->fields) as $name => $field) {
                    $fp = "{$p}/fields/" . LineMap::escape((string) $name);
                    if (preg_match(self::SLUG, (string) $name) !== 1 || str_starts_with((string) $name, 'vfb')) {
                        $this->sink->error('bad_name', $fp, sprintf('"%s" must be a slug that doesn\'t start with vfb: it\'s a variable in {vfb:entries}.', $name));
                    } elseif (in_array($name, Query::ENTRY_VARIABLES, true)) {
                        $this->sink->error('bad_name', $fp, sprintf('"%s" is already a {vfb:entries} variable (%s).', $name, implode(', ', Query::ENTRY_VARIABLES)));
                    } elseif (! is_string($field) || preg_match('/^[a-z0-9_-]+$/i', $field) !== 1) {
                        $this->sink->error('bad_type', $fp, 'Name a custom field by its short name ("fh_lede").');
                    } else {
                        $fields[(string) $name] = $field;
                    }
                }
            }
        }

        return new Query($channels, $status, $orderBy, $sort, $limit, $max, $controls, $hide, $p, $fields);
    }

    // -- helpers ----------------------------------------------------------------------------------

    /**
     * Unknown keys and missing required keys.
     *
     * @param list<string> $allowed
     * @param list<string> $required
     */
    private function keys(\stdClass $obj, string $p, array $allowed, array $required, string $what): void
    {
        foreach (array_keys(get_object_vars($obj)) as $key) {
            $key = (string) $key;
            if (in_array($key, $allowed, true)) {
                continue;
            }
            $guess = self::closest($key, $allowed);
            $style = self::styleHint($key);
            $this->sink->error(
                $style !== '' ? 'free_value' : 'unknown_key',
                $p . '/' . LineMap::escape($key),
                sprintf('Unknown key "%s" in %s.%s%s', $key, $what, $guess !== null ? " Did you mean \"{$guess}\"?" : '', $style),
            );
        }
        foreach ($required as $key) {
            if (! property_exists($obj, $key)) {
                $this->sink->error('missing_key', $p, sprintf('%s needs "%s".', ucfirst($what), $key));
            }
        }
    }

    private function string(\stdClass $obj, string $key, string $p, bool $nonEmpty = false): ?string
    {
        if (! property_exists($obj, $key)) {
            return null;
        }
        $v = $obj->{$key};
        if (! is_string($v)) {
            $this->sink->error('bad_type', "{$p}/{$key}", "{$key} must be a string.");

            return null;
        }
        if ($nonEmpty && trim($v) === '') {
            $this->sink->error('bad_value', "{$p}/{$key}", "{$key} can't be empty.");
        }

        return $v;
    }

    private function int(\stdClass $obj, string $key, string $p, int $min): ?int
    {
        if (! property_exists($obj, $key)) {
            return null;
        }
        $v = $obj->{$key};
        if (! is_int($v)) {
            $this->sink->error('bad_type', "{$p}/{$key}", sprintf('%s must be a whole number%s.', $key, is_string($v) && FreeValue::describe($v) !== null ? ' (no units)' : ''));

            return null;
        }
        if ($v < $min) {
            $this->sink->error('bad_range', "{$p}/{$key}", sprintf('%s must be at least %d.', $key, $min));
        }

        return $v;
    }

    private function bool(\stdClass $obj, string $key, string $p): ?bool
    {
        $v = $obj->{$key};
        if (! is_bool($v)) {
            $this->sink->error('bad_type', "{$p}/{$key}", "{$key} must be true or false.");

            return null;
        }

        return $v;
    }

    /** @param list<string> $values */
    private function enum(mixed $v, string $p, array $values, string $key): ?string
    {
        if (! is_string($v) || ! in_array($v, $values, true)) {
            $this->sink->error('bad_value', $p, sprintf('%s is one of: %s.', $key, implode(', ', array_map(fn ($x) => '"' . $x . '"', $values))));

            return null;
        }

        return $v;
    }

    /** @return list<mixed>|null */
    private function list(mixed $v, string $p, string $key, bool $allowEmpty = true): ?array
    {
        if (! is_array($v)) {
            $this->sink->error('bad_type', $p, "{$key} must be a list ([ … ]).");

            return null;
        }

        return $v;
    }

    /** A nearby allowed key for a typo. @param list<string> $allowed */
    private static function closest(string $key, array $allowed): ?string
    {
        $best = null;
        $bestDistance = 3;
        foreach ($allowed as $candidate) {
            $d = levenshtein(strtolower($key), strtolower($candidate));
            if ($d < $bestDistance) {
                $best = $candidate;
                $bestDistance = $d;
            }
        }

        return $best;
    }

    /** A note for a key that tries to style directly ("color", "fontSize"). */
    private static function styleHint(string $key): string
    {
        return preg_match('/^(colou?r|background|bg|font|fontsize|font_size|fontfamily|size|width|height|padding|margin|border|shadow|radius|style|css|class)/i', $key) === 1
            ? ' Parts never take free colours, sizes or fonts: offer a token group as an appearance control ({"group": …, "default": …}).'
            : '';
    }

    /** "hero.section.json" → "hero"; "patterns/x.pattern.json" → "x". */
    public static function baseName(string $file): string
    {
        return (string) preg_replace('/\.(section|component|pattern)\.json$/', '', basename($file));
    }

    /** stdClass trees → arrays, for storing (objects stay distinguishable: {} becomes an empty array). */
    public static function plain(mixed $v): mixed
    {
        if ($v instanceof \stdClass) {
            $out = [];
            foreach (get_object_vars($v) as $k => $x) {
                $out[(string) $k] = self::plain($x);
            }

            return $out;
        }
        if (is_array($v)) {
            return array_map([self::class, 'plain'], $v);
        }

        return $v;
    }
}
