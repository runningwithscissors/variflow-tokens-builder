<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Parts;

use BisonDigital\VariflowBuilder\Library\Tokens\MotionPresets;
use BisonDigital\VariflowBuilder\Library\Tokens\TokenSource;
use BisonDigital\VariflowBuilder\Library\Tokens\Where;

/**
 * The second pass: each part against the site's live token build (through the Integration API,
 * as a TokenSource) and EE's channels, category groups and upload directories (ContentLookup).
 *
 *   - schemes, token groups (with their type), variant groups and containers exist;
 *   - defaults are valid values (a deprecated default is a warning);
 *   - presets named by sections exist; minSpan sits between grid.minSpan and grid.columns;
 *   - the trees fit (TreeValidator's live pass: minSlot and minSpan against each slot);
 *   - query channels, category groups and mapped fields, entries fields' channels and mapped
 *     fields (B5.5), and image directories, exist;
 *   - the spacing group behind Space above and Space below (Spacing) has dimension tokens;
 *   - M3: an entrance or interaction control's default preset exists and is of its kind (an
 *     error), and each preset it lists does (a warning: editors aren't offered it). Only with
 *     Integration API 7: below it, motion controls are hidden and not checked (Verifier notes it).
 */
final class LiveChecker
{
    public function __construct(
        private readonly TokenSource $tokens,
        private readonly ContentLookup $content,
        private readonly int $maxDepth = 3,
    ) {
    }

    /** @return list<Issue> */
    public function check(PartSet $set): array
    {
        $issues = [];
        $grid = $this->tokens->grid();
        if ($grid === null && $set->parts !== []) {
            $issues[] = Issue::error('no_grid', 'The live token build has no grid, so sections have no layout presets and nothing can be laid out. Add grid tokens to the token file (Tokens guide: Token files › Grid and layout presets) and build.');
        }
        $spacing = null;
        foreach ($set->parts as $part) {
            $sink = new IssueSink($part->file, $part->lines);
            foreach ($part->controls as $control) {
                if ($control->builtin) {
                    // Built-in (Space above, Space below): checked once for the site, below.
                    $spacing ??= $control->group;
                    continue;
                }
                $this->control($control, $grid, $sink);
            }
            foreach ($part->fields as $field) {
                $this->field($field, $sink);
            }
            if ($part instanceof Section) {
                $this->section($part, $grid, $sink);
            } elseif ($part instanceof Component) {
                $this->component($part, $grid, $sink);
            }
            array_push($issues, ...$sink->issues);
        }
        if ($spacing !== null && ! $this->tokens->has($spacing, 'dimension')) {
            $issues[] = Issue::warning('spacing_group_missing', sprintf('Space above and Space below offer the token group "%s", but %s has no dimension tokens there, so editors get nothing to pick. Set $config[\'variflow_builder_spacing\'] to your spacing group, or to \'n\' to turn them off.', $spacing, Where::of($this->tokens)));
        }
        if ($grid !== null) {
            $trees = new TreeValidator($set, $this->maxDepth, $this->tokens);
            foreach ($set->sections() as $s) {
                array_push($issues, ...$trees->sectionTree($s));
            }
            foreach ($set->patterns() as $p) {
                array_push($issues, ...$trees->pattern($p));
            }
        }

        return $issues;
    }

    /** @param array<string, mixed>|null $grid */
    private function control(Control $c, ?array $grid, IssueSink $sink): void
    {
        $p = $c->pointer;
        switch ($c->kind) {
            case Control::LOOK:
                foreach ($c->schemes ?? [] as $i => $scheme) {
                    if (! $this->tokens->has('scheme:' . $scheme)) {
                        $sink->error('scheme_missing', "{$p}/schemes/{$i}", sprintf('%s has no scheme "%s".', Where::cap($this->tokens), $scheme));
                    }
                }
                if ($c->default !== 'inherit' && ($c->schemes === null || in_array($c->default, $c->schemes, true)) && ! $this->tokens->has('scheme:' . $c->default)) {
                    $sink->error('default_invalid', "{$p}/default", sprintf('The default scheme "%s" isn\'t in %s.', $c->default, Where::of($this->tokens)));
                }

                return;
            case Control::VARIANT:
                $groups = $this->tokens->variants($c->variantGroup());
                if ($groups === []) {
                    $sink->error('variant_group_missing', "{$p}/group", Where::design($this->tokens)
                        ? sprintf('design.json has no variants for %s. Add them under "variants": { "%s": { "variants": { … } } }.', $c->variantGroup(), $c->variantKey())
                        : sprintf('The live build has no component variants for %s. Declare them in the token file (Tokens guide: Component variants) and build.', $c->variantGroup()));

                    return;
                }
                $refs = array_map(fn ($v) => (string) $v['ref'], (array) $groups[0]['variants']);
                if (! in_array($c->default, $refs, true)) {
                    $sink->error('default_invalid', "{$p}/default", sprintf('The default "%s" isn\'t one of %s\'s variants (%s).', $c->default, $c->variantGroup(), implode(', ', $refs)));
                }

                return;
            case Control::ENTRANCE:
            case Control::INTERACTION:
                $this->motion($c, $sink);

                return;
            case Control::STAGGER:
                return;
            case Control::CONTAINER:
                if ($grid === null) {
                    return;
                }
                $containers = array_keys((array) ($grid['containers'] ?? []));
                foreach ($c->allowed as $i => $width) {
                    if ($width !== 'full' && ! in_array($width, $containers, true)) {
                        $sink->error('container_missing', "{$p}/allowed/{$i}", sprintf('The grid has no "%s" container (it has %s). Add %s to %s, or list "allowed" without it.', $width, $containers === [] ? 'none' : implode(', ', $containers), Where::design($this->tokens) ? 'grid.containers.' . $width : 'grid.container.' . $width, Where::file($this->tokens)));
                    }
                }

                return;
            default:
                $this->tokenControl($c, $sink);
        }
    }

    /** M3: the presets an entrance or interaction control names, against the live build's. */
    private function motion(Control $c, IssueSink $sink): void
    {
        $all = MotionPresets::of($this->tokens);
        if ($all === null) {
            return;
        }
        $p = $c->pointer;
        $kind = MotionPresets::KINDS[$c->kind];
        $what = fn (string $name): ?string => ! isset($all[$name]) ? null : (string) $all[$name]['kind'];
        $names = implode(', ', array_keys(array_filter($all, fn ($x) => $x['kind'] === $kind))) ?: 'none';
        foreach ($c->motions ?? [] as $i => $name) {
            $is = $what($name);
            if ($is === null) {
                $sink->warning('motion_missing', "{$p}/allowed/{$i}", sprintf('%s has no motion preset "%s" (its %ss: %s), so editors aren\'t offered it.', Where::cap($this->tokens), $name, $kind, $names));
            } elseif ($is !== $kind) {
                $sink->error('motion_wrong_kind', "{$p}/allowed/{$i}", sprintf('"%s" is an %s preset; "%s" offers %ss.', $name, $is, $c->name, $kind));
            }
        }
        if ($c->default === Control::NONE) {
            return;
        }
        $is = $what($c->default);
        if ($is === null) {
            $sink->error('motion_unknown', "{$p}/default", sprintf('The default "%s" isn\'t a motion preset in %s (its %ss: %s).', $c->default, Where::of($this->tokens), $kind, $names));
        } elseif ($is !== $kind) {
            $sink->error('motion_wrong_kind', "{$p}/default", sprintf('The default "%s" is an %s preset; "%s" takes an %s.', $c->default, $is, $c->name, $kind));
        }
    }

    private function tokenControl(Control $c, IssueSink $sink): void
    {
        $p = $c->pointer;
        $groups = $c->tokenGroups();
        $many = count($groups) > 1;
        foreach ($groups as $i => $group) {
            $at = $many ? "{$p}/group/{$i}" : "{$p}/group";
            if ($this->tokens->tokens($group) === [] && $this->tokens->has($group)) {
                $sink->error('not_a_group', $at, sprintf('%s is a single token; "%s" needs a group of them to pick from.', $group, $c->name));

                return;
            }
            if (! $this->tokens->has($group, $c->type)) {
                if ($c->type !== null && $this->tokens->has($group)) {
                    $sink->error('group_wrong_type', $at, sprintf('%s has no %s tokens in %s, so it can\'t back "%s".', $group, $c->type, Where::of($this->tokens), $c->name));
                } else {
                    $sink->error('group_missing', $at, sprintf('%s has no token group %s.', Where::cap($this->tokens), $group));
                }

                return;
            }
        }
        if (! $c->holds($c->default)) {
            $sink->error('bad_default', "{$p}/default", $many
                ? sprintf('The default "%s" isn\'t in any of the groups %s: name one of their tokens.', $c->default, $c->groupLabel())
                : sprintf('The default "%s" isn\'t in the group %s: name one of its tokens, such as "%s.md".', $c->default, $groups[0], $groups[0]));

            return;
        }
        if (! $this->tokens->has($c->default, $c->type)) {
            $sink->error('default_invalid', "{$p}/default", sprintf('The default "%s" isn\'t a %stoken in %s.', $c->default, $c->type !== null ? $c->type . ' ' : '', Where::of($this->tokens)));

            return;
        }
        if ($this->tokens->tokens($c->default) !== []) {
            $sink->error('default_invalid', "{$p}/default", sprintf('The default "%s" is a group; name one of its tokens.', $c->default));

            return;
        }
        foreach ($groups as $group) {
            foreach ($this->tokens->tokens($group, $c->type) as $t) {
                if ($t['path'] !== $c->default) {
                    continue;
                }
                if (! empty($t['deprecated'])) {
                    $sink->warning('default_deprecated', "{$p}/default", sprintf('The default %s is deprecated.', $c->default));
                }
                // 1.3.0: a hidden token is never offered, so it makes a poor default.
                if (! empty($t['hidden'])) {
                    $sink->warning('default_hidden', "{$p}/default", sprintf('The default %s is hidden from editors in ' . Where::file($this->tokens) . ', so they can\'t pick it again once they change it.', $c->default));
                }
            }
        }
    }

    private function field(Field $field, IssueSink $sink): void
    {
        if ($field->type === 'entries') {
            // B5.5: as a query's channels and mapped fields.
            $channels = Picks::channels($field);
            foreach ($channels as $i => $channel) {
                if (! $this->content->channel($channel)) {
                    $sink->error('channel_missing', "{$field->pointer}/channels/{$i}", sprintf('This site has no channel "%s".', $channel));
                }
            }
            foreach (Picks::mapped($field) as $name => $short) {
                $found = false;
                foreach ($channels as $channel) {
                    $found = $found || $this->content->channelField($channel, $short);
                }
                if (! $found) {
                    $sink->error('field_missing', "{$field->pointer}/fields/{$name}", sprintf('None of %s has a custom field "%s".', implode(', ', $channels), $short));
                }
            }

            return;
        }
        $dirs = $field->options['directories'] ?? null;
        if (! is_array($dirs)) {
            return;
        }
        foreach ($dirs as $i => $dir) {
            if ((is_int($dir) || is_string($dir)) && ! $this->content->uploadDirectory($dir)) {
                $sink->error('directory_missing', "{$field->pointer}/directories/{$i}", sprintf('This site has no upload directory "%s".', $dir));
            }
        }
    }

    /** @param array<string, mixed>|null $grid */
    private function section(Section $s, ?array $grid, IssueSink $sink): void
    {
        if ($grid === null || $s->presets === null) {
            return;
        }
        $names = array_map(fn ($p) => (string) $p['name'], (array) $grid['presets']);
        foreach ($s->presets as $i => $name) {
            if (! in_array($name, $names, true)) {
                $sink->error('preset_missing', "/presets/{$i}", sprintf('%s has no layout preset "%s" (it has %s).', Where::cap($this->tokens), $name, implode(', ', $names)));
            }
        }
    }

    /** @param array<string, mixed>|null $grid */
    private function component(Component $c, ?array $grid, IssueSink $sink): void
    {
        if ($grid !== null) {
            $columns = (int) $grid['columns'];
            $gridMin = (int) ($grid['minSpan'] ?? 1);
            if ($c->minSpan !== null && ($c->minSpan < $gridMin || $c->minSpan > $columns)) {
                $sink->error('min_span_range', '/minSpan', sprintf('minSpan %d is outside the grid: between grid.minSpan (%d) and grid.columns (%d).', $c->minSpan, $gridMin, $columns));
            }
            if ($c->narrowLayout !== null) {
                $below = $c->narrowLayout['below'];
                $min = $c->effectiveMinSpan($gridMin);
                if ($below > $columns) {
                    $sink->error('narrow_range', '/narrowLayout/below', sprintf('below %d is wider than the grid (%d columns): the narrow layout would always be used.', $below, $columns));
                } elseif ($below <= $min) {
                    $sink->warning('narrow_unused', '/narrowLayout/below', sprintf('below %d is at or under the narrowest slot %s fits (%d columns), so the narrow layout is never used.', $below, $c->name, $min));
                }
            }
        }
        if ($c->query === null) {
            return;
        }
        foreach ($c->query->channels as $i => $channel) {
            if (! $this->content->channel($channel)) {
                $sink->error('channel_missing', "/query/channels/{$i}", sprintf('This site has no channel "%s".', $channel));
            }
        }
        foreach ($c->query->fields as $name => $field) {
            $found = false;
            foreach ($c->query->channels as $channel) {
                $found = $found || $this->content->channelField($channel, $field);
            }
            if (! $found) {
                $sink->error('field_missing', "/query/fields/{$name}", sprintf('None of %s has a custom field "%s".', implode(', ', $c->query->channels), $field));
            }
        }
        foreach ($c->query->controls as $control) {
            if ($control['type'] === 'category' && (is_int($control['group']) || is_string($control['group'])) && ! $this->content->categoryGroup($control['group'])) {
                $sink->error('category_group_missing', $control['pointer'] . '/group', sprintf('This site has no category group "%s".', $control['group']));
            }
        }
    }
}
