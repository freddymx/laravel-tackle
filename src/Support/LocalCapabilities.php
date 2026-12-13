<?php

namespace Tackle\Support;

use Illuminate\Support\Facades\Http;

/**
 * Asks a local server what it can actually do.
 *
 * A model that cannot call tools cannot drive an agent, and the failure
 * shows up much later as an agent that edits nothing. One request with a
 * single tool schema settles the question before a session starts.
 */
class LocalCapabilities
{
    /**
     * Whether the server's models can call tools.
     *
     * Null when the server could not be asked — a dead server, a model the
     * server does not have, or an error. "Unknown" is an honest answer, and
     * it is different from "no".
     */
    public function supportsTools(LocalEndpoint $endpoint, string $model): ?bool
    {
        try {
            $response = Http::timeout($this->timeout())->post($endpoint->base().'/chat/completions', [
                'model' => $model,
                'messages' => [
                    ['role' => 'user', 'content' => 'What is the weather in Madrid? Use the tool to find out.'],
                ],
                'tools' => [
                    [
                        'type' => 'function',
                        'function' => [
                            'name' => 'get_weather',
                            'description' => 'Get the current weather for a city.',
                            'parameters' => [
                                'type' => 'object',
                                'properties' => [
                                    'city' => ['type' => 'string'],
                                ],
                                'required' => ['city'],
                            ],
                        ],
                    ],
                ],
                'tool_choice' => 'auto',
                'max_tokens' => 64,
            ]);
        } catch (\Throwable) {
            return null;
        }

        if (! $response->successful()) {
            return null;
        }

        $payload = $response->json();
        $message = is_array($payload) ? ($payload['choices'][0]['message'] ?? null) : null;

        if (! is_array($message)) {
            return false;
        }

        return ! empty($message['tool_calls']);
    }

    /**
     * The request timeout. A local server may be loading the model on this
     * very request, so the timeout a run uses is the one to probe with.
     */
    public function timeout(): int
    {
        return (int) config('tackle.local.timeout', 300);
    }
}
