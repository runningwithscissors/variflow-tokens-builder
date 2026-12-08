<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Parts;

/**
 * An appearance control, backed only by tokens:
 *   look       a scheme: `schemes` (null = all), default a scheme name or "inherit"
 *   variant    a component variant group: `group` ("component.button"), default "button:primary"
 *   container  sections only: `allowed` (default, wide, full), default one of them
 *   token      any other name (spacing, gap, tone…): a token `group`, or a list of them
 *              (`groups`), optional token `type`, default a token in one of them ("space.xl")
 *   entrance   M3 (1.2.0): a motion preset that plays as the part comes into view (sections,
 *              components; a section's also offers its layouts one): `motions` (null = all),
 *              default a preset name or "none". Stored as "motion:rise" in `appearance`.
 *   interaction  M3: a hover and focus preset (components): `motions`, default a name or "none"
 *   stagger    M3: sections and containers (and listing components): their children's entrances
 *              play one after another. Default "y" or "" (on or off); stored as true or false.
 *
 * A built-in control (Spacing: Space above, Space below) isn't in the schema: Builder gives it to
 * every component. Its default is "" (the site's own spacing; nothing is output).
 */
final class Control
{
    public const LOOK = 'look';
    public const VARIANT = 'variant';
    public const CONTAINER = 'container';
    public const TOKEN = 'token';
    public const ENTRANCE = 'entrance';
    public const INTERACTION = 'interaction';
    public const STAGGER = 'stagger';

    /** The motion controls' kinds (and names: a motion control is named after its kind). */
    public const MOTION = [self::ENTRANCE, self::INTERACTION, self::STAGGER];

    /** An entrance or interaction control's "no preset". */
    public const NONE = 'none';

    /**
     * @param list<string>|null $schemes look: the schemes offered, null for all
     * @param list<string>      $allowed container: the widths offered
     * @param list<string>      $groups  token: every group when the schema lists several (`group`
     *                                   is the first); empty for one
     * @param list<string>|null $motions entrance, interaction: the presets offered, null for all
     */
    public function __construct(
        public readonly string $name,
        public readonly string $kind,
        public readonly string $label,
        public readonly string $default,
        public readonly string $pointer,
        public readonly ?string $group = null,
        public readonly ?string $type = null,
        public readonly ?array $schemes = null,
        public readonly array $allowed = [],
        public readonly array $groups = [],
        public readonly bool $builtin = false,
        public readonly ?array $motions = null,
    ) {
    }

    /** M3: an entrance, interaction or stagger control. */
    public function isMotion(): bool
    {
        return in_array($this->kind, self::MOTION, true);
    }

    /** M3: an entrance or interaction control offers this preset (by name). */
    public function offers(string $name): bool
    {
        return $this->motions === null || in_array($name, $this->motions, true);
    }

    /** A token control's groups: its one `group`, or each one the schema lists. @return list<string> */
    public function tokenGroups(): array
    {
        return $this->groups !== [] ? $this->groups : ($this->group === null ? [] : [$this->group]);
    }

    /** Whether a token is in one of the control's groups. */
    public function holds(string $token): bool
    {
        foreach ($this->tokenGroups() as $group) {
            if (str_starts_with($token, $group . '.')) {
                return true;
            }
        }

        return false;
    }

    /** The groups for a message: "color.action", "color.action, color.feedback", or the first three "and 6 more". */
    public function groupLabel(): string
    {
        $groups = $this->tokenGroups();

        return count($groups) > 4 ? sprintf('%s and %d more', implode(', ', array_slice($groups, 0, 3)), count($groups) - 3) : implode(', ', $groups);
    }

    /** The variant group's key: "component.button" and "button" are both "button". */
    public function variantKey(): string
    {
        $group = (string) $this->group;

        return str_contains($group, '.') ? substr($group, strrpos($group, '.') + 1) : $group;
    }

    /** The variant group's path: "button" is "component.button". */
    public function variantGroup(): string
    {
        $group = (string) $this->group;

        return str_contains($group, '.') ? $group : 'component.' . $group;
    }

    /** One line for the CP and the JSON report: "space (space.xl)", "light, dark (light)". */
    public function summary(): string
    {
        return match ($this->kind) {
            self::LOOK => ($this->schemes === null ? 'all schemes' : implode(', ', $this->schemes)) . ' (' . $this->default . ')',
            self::CONTAINER => implode(', ', $this->allowed) . ' (' . $this->default . ')',
            self::ENTRANCE, self::INTERACTION => ($this->motions === null ? 'all presets' : implode(', ', $this->motions)) . ' (' . $this->default . ')',
            self::STAGGER => $this->default === '' ? 'off' : 'on',
            default => $this->groupLabel() . ($this->type !== null ? ' · ' . $this->type : '') . ' (' . ($this->default === '' ? 'standard' : $this->default) . ')' . ($this->builtin ? ' · built in' : ''),
        };
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return array_filter([
            'name' => $this->name,
            'kind' => $this->kind,
            'label' => $this->label,
            'default' => $this->kind === self::STAGGER ? $this->default !== '' : $this->default,
            'group' => count($this->groups) > 1 ? $this->groups : $this->group,
            'type' => $this->type,
            'schemes' => $this->kind === self::LOOK ? ($this->schemes ?? 'all') : null,
            'allowed' => $this->kind === self::CONTAINER ? $this->allowed : (in_array($this->kind, [self::ENTRANCE, self::INTERACTION], true) ? ($this->motions ?? 'all') : null),
        ], fn ($v) => $v !== null);
    }
}
