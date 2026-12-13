<?php

use Illuminate\Http\Client\ConnectionException;
use Tackle\Support\LocalEndpoint;
use Tackle\Support\LocalCapabilities;

it('knows a server whose model calls tools', function () {
    Http::fake([
        '*' => Http::response([
            'choices' => [
                ['message' => ['role' => 'assistant', 'tool_calls' => [['id' => '1', 'type' => 'function', 'function' => ['name' => 'get_weather', 'arguments' => '{"city":"Madrid"}']]]]],
            ],
        ], 200),
    ]);

    expect((new LocalCapabilities)->supportsTools(LocalEndpoint::fromUrl('http://127.0.0.1:8000'), 'qwen3-8b'))->toBeTrue();
});

it('knows a server whose model answers without calling tools', function () {
    Http::fake([
        '*' => Http::response([
            'choices' => [['message' => ['role' => 'assistant', 'content' => 'It is sunny.']]],
        ], 200),
    ]);

    expect((new LocalCapabilities)->supportsTools(LocalEndpoint::fromUrl('http://127.0.0.1:8000'), 'qwen3-8b'))->toBeFalse();
});

it('cannot tell when the server does not answer', function () {
    Http::fake(fn () => throw new ConnectionException('Connection refused'));

    expect((new LocalCapabilities)->supportsTools(LocalEndpoint::fromUrl('http://127.0.0.1:8000'), 'qwen3-8b'))->toBeNull();
});

it('cannot tell when the server rejects the request', function () {
    Http::fake(['*' => Http::response(['error' => 'model not found'], 404)]);

    expect((new LocalCapabilities)->supportsTools(LocalEndpoint::fromUrl('http://127.0.0.1:8000'), 'missing-model'))->toBeNull();
});
