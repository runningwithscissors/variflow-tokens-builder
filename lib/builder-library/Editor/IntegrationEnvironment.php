<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Editor;

/**
 * The editor's environment over Variflow Tokens' Integration API (options() and picker(), passed
 * as a plain object so Builder names no Tokens class), with EE's categories, channel names and
 * file picker as closures. EE: Service\Editor; the browser fixture passes its own closures.
 * S1: without Tokens ($api null), pickers come from the design file ($design).
 */
final class IntegrationEnvironment implements EditorEnvironment
{
    /**
     * @param \Closure(int|string): list<array{value: string, label: string}> $categories
     * @param \Closure(string): string                                         $channelLabel
     * @param (\Closure(int|string): ?string)|null                             $fileLink
     */
    public function __construct(
        private readonly ?object $api,
        private readonly int $siteId,
        private readonly \Closure $categories,
        private readonly \Closure $channelLabel,
        private readonly ?\Closure $fileLink = null,
        private readonly ?DesignPickers $design = null,
    ) {
    }

    public function picker(array $settings, string $label): ?array
    {
        if ($this->api === null) {
            // S1: no Tokens, so the design file's pickers (null when there's no design source).
            return $this->design?->payload($settings, $label);
        }
        $api = $this->api;
        try {
            $config = $api->picker($api->options($settings, $this->siteId), '', 'vfb', $label);
            $payload = $config->toArray()['payload'] ?? null;
        } catch (\Throwable) {
            return null;
        }
        if (! is_array($payload) || empty($payload['built'])) {
            return null;
        }
        // The editor sets each control's value itself; drop what describes the empty one.
        unset($payload['value']);

        return $payload;
    }

    public function categories(int|string $group): array
    {
        return ($this->categories)($group);
    }

    public function channelLabel(string $channel): string
    {
        return ($this->channelLabel)($channel);
    }

    public function fileLink(int|string $directories): ?string
    {
        return $this->fileLink === null ? null : ($this->fileLink)($directories);
    }
}
