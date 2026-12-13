<?php

namespace Tackle\Support;

/**
 * A local server that answered: where it is, what models it serves, and how
 * quickly it answered.
 */
class LocalServer
{
    /**
     * @param  array<int, array{id: string, context_tokens: ?int}>  $models
     */
    public function __construct(
        private readonly LocalEndpoint $endpoint,
        private readonly array $models = [],
        private readonly int $latencyMs = 0,
    ) {}

    public function endpoint(): LocalEndpoint
    {
        return $this->endpoint;
    }

    /**
     * @return array<int, array{id: string, context_tokens: ?int}>
     */
    public function models(): array
    {
        return $this->models;
    }

    /**
     * @return array<int, string>
     */
    public function modelIds(): array
    {
        return array_values(array_map(
            fn (array $model) => (string) $model['id'],
            $this->models
        ));
    }

    public function latencyMs(): int
    {
        return $this->latencyMs;
    }

    public function label(): string
    {
        return $this->endpoint->label();
    }

    /**
     * The context window of one model, in tokens, as the server reported it.
     */
    public function contextTokens(?string $model = null): ?int
    {
        $model ??= $this->modelIds()[0] ?? null;

        if ($model === null) {
            return null;
        }

        return LocalModels::contextTokens($this->models, $model);
    }
}
