<?php

declare(strict_types=1);

namespace BisonDigital\VariflowBuilder\Library\Tokens;

/**
 * TokenSource over Variflow Tokens' Integration API for one site. Takes the service as a plain
 * object (ee('variflow:Integration'), or a test fake with the same public methods), so Builder
 * never names a Tokens class: the API boundary (docs/builder.md). Results are cached for the
 * request; the API itself never throws.
 */
final class IntegrationTokens implements TokenSource
{
    /** @var array<string, mixed> */
    private array $cache = [];

    public function __construct(private readonly object $api, private readonly int $siteId)
    {
    }

    /** The service's Integration::API_VERSION, or 0 when it has none. */
    public static function apiVersion(object $api): int
    {
        $const = get_class($api) . '::API_VERSION';

        return defined($const) ? (int) constant($const) : 0;
    }

    public function has(string $path, ?string $type = null): bool
    {
        return $this->cache['has:' . $path . '|' . $type] ??= (bool) $this->api->has($this->siteId, $path, $type);
    }

    public function tokens(string $group, ?string $type = null): array
    {
        return $this->cache['tokens:' . $group . '|' . $type] ??= (array) $this->api->tokens($this->siteId, $group, $type);
    }

    public function grid(): ?array
    {
        if (! array_key_exists('grid', $this->cache)) {
            $this->cache['grid'] = $this->api->grid($this->siteId);
        }

        return $this->cache['grid'];
    }

    public function variants(?string $group = null): array
    {
        return $this->cache['variants:' . $group] ??= (array) $this->api->variants($this->siteId, $group);
    }

    /** M3: Integration API 7's motion(), or null below it. */
    public function motion(): ?array
    {
        if (! array_key_exists('motion', $this->cache)) {
            $this->cache['motion'] = self::apiVersion($this->api) >= 7 && method_exists($this->api, 'motion')
                ? array_values(array_filter((array) $this->api->motion($this->siteId), fn ($p) => is_array($p) && is_string($p['name'] ?? null) && in_array($p['kind'] ?? null, ['entrance', 'interaction'], true)))
                : null;
        }

        return $this->cache['motion'];
    }

    public function output(string $reference, string $modifier = ''): string
    {
        return $this->cache['out:' . $reference . '|' . $modifier] ??= (string) $this->api->output($reference, $modifier === '' ? [] : ['modifier' => $modifier], $this->siteId);
    }
}
