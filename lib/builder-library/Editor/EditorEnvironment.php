<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Editor;

/**
 * What the editor's data needs from outside the Library: Tokens' picker payloads (through the
 * Integration API), EE's categories, channel names and file picker. EE: Service\EeEditorEnvironment;
 * tests and the browser fixture have their own.
 */
interface EditorEnvironment
{
    /**
     * A <vf-picker> payload (PickerConfig::toArray()['payload']) for these picker settings (as
     * Integration::options() takes them), with no value; null when Tokens can't draw one.
     *
     * @param array<string, mixed> $settings
     * @return array<string, mixed>|null
     */
    public function picker(array $settings, string $label): ?array;

    /** A category group's categories, by URL title. @return list<array{value: string, label: string}> */
    public function categories(int|string $group): array;

    /** A channel's title ("Journal") by its short name; the name when unknown. */
    public function channelLabel(string $channel): string;

    /** EE's file picker link (HTML) for an image field's directories ("all", an ID or a name); null outside the CP. */
    public function fileLink(int|string $directories): ?string;
}
