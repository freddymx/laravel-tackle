<?php

namespace Tackle\Support;

use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Finds the AI servers running on this machine or the local network.
 *
 * Every OpenAI-compatible server exposes GET /v1/models, so that is the
 * probe: a server that answers with a model list is a server, and one that
 * answers with anything else is not. Candidates are probed in parallel
 * because most of them are not there, and a refused connection is fast but
 * a black-holed one waits for the timeout.
 */
class LocalDiscovery
{
    /**
     * The endpoints worth probing, in the order they are tried.
     *
     * @return array<int, LocalEndpoint>
     */
    public function candidates(): array
    {
        $candidates = [];

        foreach ((array) config('tackle.local.endpoints', []) as $url) {
            $this->add($candidates, (string) $url);
        }

        foreach ((array) config('tackle.local.hosts', []) as $host) {
            $this->add($candidates, (string) $host);
        }

        foreach ((array) config('tackle.local.ports', []) as $port) {
            foreach (['127.0.0.1', 'localhost'] as $host) {
                $this->add($candidates, "http://{$host}:{$port}");
            }
        }

        $configured = $this->configuredEndpoint();

        if ($configured !== null) {
            $candidates[$configured->base()] = $configured;
        }

        return array_values($candidates);
    }

    /**
     * The servers that answered.
     *
     * @return array<int, LocalServer>
     */
    public function discover(): array
    {
        $candidates = $this->candidates();

        if ($candidates === []) {
            return [];
        }

        $timings = [];

        $responses = collect(Http::pool(function (Pool $pool) use ($candidates, &$timings) {
            $requests = [];

            foreach ($candidates as $endpoint) {
                $key = $endpoint->base();

                $requests[] = $pool->as($key)
                    ->timeout($this->probeTimeout())
                    ->withOptions([
                        // Guzzle reports the time each transfer took, which
                        // is how a table can say how fast a server answered.
                        'on_stats' => function ($stats) use (&$timings, $key) {
                            $timings[$key] = (int) round(($stats->getHandlerStats()['total_time'] ?? 0) * 1000);
                        },
                    ])
                    ->get($key.'/models');
            }

            return $requests;
        }));

        $servers = [];

        foreach ($candidates as $endpoint) {
            $key = $endpoint->base();
            $response = $responses[$key] ?? null;

            // A refused connection arrives as the exception itself.
            if (! $response instanceof Response || ! $response->successful()) {
                continue;
            }

            $payload = $response->json();

            // The shape is the test: a model list means an OpenAI-compatible
            // server, anything else means something else is listening.
            if (! is_array($payload) || ! isset($payload['data']) || ! is_array($payload['data'])) {
                continue;
            }

            $servers[] = new LocalServer(
                $endpoint,
                LocalModels::fromResponse($payload),
                (int) ($timings[$key] ?? 0),
            );
        }

        return $servers;
    }

    public function probeTimeout(): int
    {
        return (int) config('tackle.local.probe_timeout', 2);
    }

    /**
     * @param  array<string, LocalEndpoint>  $candidates
     */
    private function add(array &$candidates, string $url): void
    {
        $endpoint = LocalEndpoint::fromUrl($url);

        if ($endpoint !== null) {
            $candidates[$endpoint->base()] = $endpoint;
        }
    }

    /**
     * The provider the application is already configured to use, when that
     * provider is a local server.
     */
    private function configuredEndpoint(): ?LocalEndpoint
    {
        $provider = (string) config('tackle.provider', 'anthropic');
        $url = config("ai.providers.{$provider}.url");

        if (! is_string($url) || $url === '') {
            return null;
        }

        $endpoint = LocalEndpoint::fromUrl($url);

        return $endpoint?->isLocal() === true ? $endpoint : null;
    }
}
