<?php

use Tackle\Support\LocalEndpoint;
use Tackle\Support\LocalModels;
use Tackle\Support\LocalServer;

it('reads the models a server serves', function () {
    $models = LocalModels::fromResponse([
        'data' => [
            ['id' => 'qwen3-8b'],
            ['id' => 'llama-3.3-70b'],
        ],
    ]);

    expect($models)->toHaveCount(2)
        ->and($models[0]['id'])->toBe('qwen3-8b')
        ->and($models[0]['context_tokens'])->toBeNull();
});

it('reads the context window under any of the names servers use', function () {
    expect(LocalModels::fromResponse(['data' => [['id' => 'a', 'context_length' => 32768]]])[0]['context_tokens'])->toBe(32768)
        ->and(LocalModels::fromResponse(['data' => [['id' => 'a', 'max_model_len' => 8192]]])[0]['context_tokens'])->toBe(8192)
        ->and(LocalModels::fromResponse(['data' => [['id' => 'a', 'n_ctx' => 4096]]])[0]['context_tokens'])->toBe(4096)
        ->and(LocalModels::fromResponse(['data' => [['id' => 'a', 'max_context_length' => 16384]]])[0]['context_tokens'])->toBe(16384)
        ->and(LocalModels::fromResponse(['data' => [['id' => 'a', 'context_window' => 2048]]])[0]['context_tokens'])->toBe(2048);
});

it('ignores a payload that is not a model list', function () {
    expect(LocalModels::fromResponse(['error' => 'not found']))->toBe([])
        ->and(LocalModels::fromResponse([]))->toBe([])
        ->and(LocalModels::fromResponse(['data' => 'nope']))->toBe([])
        ->and(LocalModels::fromResponse(['data' => [['no-id' => true]]]))->toBe([]);
});

it('finds the context window of one model', function () {
    $models = LocalModels::fromResponse([
        'data' => [
            ['id' => 'small', 'max_model_len' => 8192],
            ['id' => 'large', 'max_model_len' => 65536],
        ],
    ]);

    expect(LocalModels::contextTokens($models, 'large'))->toBe(65536)
        ->and(LocalModels::contextTokens($models, 'small'))->toBe(8192)
        ->and(LocalModels::contextTokens($models, 'missing'))->toBeNull();
});

it('describes a server that answered', function () {
    $endpoint = LocalEndpoint::fromUrl('http://127.0.0.1:8000');
    $server = new LocalServer($endpoint, LocalModels::fromResponse([
        'data' => [['id' => 'qwen3-8b', 'max_model_len' => 32768]],
    ]), 12);

    expect($server->label())->toBe('http://127.0.0.1:8000/v1')
        ->and($server->modelIds())->toBe(['qwen3-8b'])
        ->and($server->latencyMs())->toBe(12)
        ->and($server->contextTokens())->toBe(32768)
        ->and($server->contextTokens('qwen3-8b'))->toBe(32768);
});
