<?php

namespace Tackle\Support;

/**
 * Reads a local server's model list.
 *
 * Servers report the same idea under different names — vLLM says
 * "max_model_len", llama.cpp says "n_ctx", others say "context_length" — so
 * every known spelling is read and the first one present wins.
 */
class LocalModels
{
    /**
     * The keys a server may use to report a model's context window, in
     * preference order.
     *
     * @var array<int, string>
     */
    private const CONTEXT_KEYS = [
        'context_length',
        'max_model_len',
        'n_ctx',
        'max_context_length',
        'context_window',
    ];

    /**
     * The models a server serves, from a "/models" payload.
     *
     * @param  array<string, mixed>  $payload
     * @return array<int, array{id: string, context_tokens: ?int}>
     */
    public static function fromResponse(array $payload): array
    {
        $data = $payload['data'] ?? null;

        if (! is_array($data)) {
            return [];
        }

        $models = [];

        foreach ($data as $entry) {
            if (! is_array($entry) || ! isset($entry['id']) || ! is_string($entry['id'])) {
                continue;
            }

            $models[] = [
                'id' => $entry['id'],
                'context_tokens' => self::contextTokensFrom($entry),
            ];
        }

        return $models;
    }

    /**
     * The context window of one model, in tokens, as the server reported it.
     *
     * @param  array<int, array{id: string, context_tokens: ?int}>  $models
     */
    public static function contextTokens(array $models, string $id): ?int
    {
        foreach ($models as $model) {
            if (($model['id'] ?? null) === $id) {
                return $model['context_tokens'] ?? null;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $entry
     */
    private static function contextTokensFrom(array $entry): ?int
    {
        foreach (self::CONTEXT_KEYS as $key) {
            $value = $entry[$key] ?? null;

            if (is_numeric($value) && (int) $value > 0) {
                return (int) $value;
            }
        }

        return null;
    }
}
