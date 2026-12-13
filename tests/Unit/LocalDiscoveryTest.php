<?php

use Illuminate\Http\Client\ConnectionException;
use Tackle\Support\LocalDiscovery;

beforeEach(function () {
    config()->set('tackle.local.endpoints', []);
    config()->set('tackle.local.hosts', []);
    config()->set('tackle.local.ports', []);
    config()->set('tackle.provider', 'anthropic');
    config()->set('ai.providers.anthropic', ['url' => 'https://api.anthropic.com/v1']);
});

it('finds a server that answers the models endpoint', function () {
    config()->set('tackle.local.endpoints', ['http://127.0.0.1:8000']);

    Http::fake([
        '127.0.0.1:8000/v1/models' => Http::response(['data' => [['id' => 'qwen3-8b']]], 200),
    ]);

    $servers = (new LocalDiscovery)->discover();

    expect($servers)->toHaveCount(1)
        ->and($servers[0]->label())->toBe('http://127.0.0.1:8000/v1')
        ->and($servers[0]->modelIds())->toBe(['qwen3-8b']);
});

it('ignores a server that does not speak the OpenAI protocol', function () {
    config()->set('tackle.local.endpoints', ['http://127.0.0.1:8000']);

    Http::fake([
        '*' => Http::response(['error' => 'this is not a model list'], 200),
    ]);

    expect((new LocalDiscovery)->discover())->toBe([]);
});

it('ignores a server that does not answer', function () {
    config()->set('tackle.local.endpoints', ['http://127.0.0.1:8000']);

    Http::fake(['*' => Http::response('', 502)]);

    expect((new LocalDiscovery)->discover())->toBe([]);
});

it('survives a refused connection', function () {
    config()->set('tackle.local.endpoints', ['http://127.0.0.1:8000']);

    Http::fake(fn () => throw new ConnectionException('Connection refused'));

    expect((new LocalDiscovery)->discover())->toBe([]);
});

it('reports a server that has no model loaded', function () {
    config()->set('tackle.local.endpoints', ['http://127.0.0.1:8000']);

    Http::fake(['*' => Http::response(['data' => []], 200)]);

    $servers = (new LocalDiscovery)->discover();

    expect($servers)->toHaveCount(1)
        ->and($servers[0]->modelIds())->toBe([]);
});

it('probes the well-known ports on loopback', function () {
    config()->set('tackle.local.ports', [8000, 1234]);

    $candidates = collect((new LocalDiscovery)->candidates())->map(fn ($endpoint) => $endpoint->base());

    expect($candidates->all())->toContain('http://127.0.0.1:8000/v1')
        ->and($candidates->all())->toContain('http://localhost:8000/v1')
        ->and($candidates->all())->toContain('http://127.0.0.1:1234/v1');
});

it('probes the declared hosts and endpoints', function () {
    config()->set('tackle.local.hosts', ['omarchy:13305']);
    config()->set('tackle.local.endpoints', ['http://127.0.0.1:9000/v1']);

    $candidates = collect((new LocalDiscovery)->candidates())->map(fn ($endpoint) => $endpoint->base());

    expect($candidates->all())->toContain('http://omarchy:13305/v1')
        ->and($candidates->all())->toContain('http://127.0.0.1:9000/v1');
});

it('probes the provider the application already uses when it is local', function () {
    config()->set('tackle.provider', 'openai-compatible');
    config()->set('ai.providers.openai-compatible', ['url' => 'http://192.168.1.50:8000/v1']);

    $candidates = collect((new LocalDiscovery)->candidates())->map(fn ($endpoint) => $endpoint->base());

    expect($candidates->all())->toContain('http://192.168.1.50:8000/v1');
});

it('does not probe a cloud provider', function () {
    $candidates = collect((new LocalDiscovery)->candidates())->map(fn ($endpoint) => $endpoint->base());

    expect($candidates->all())->not->toContain('https://api.anthropic.com/v1');
});

it('never asks the same server twice', function () {
    config()->set('tackle.local.ports', [8000]);
    config()->set('tackle.local.endpoints', ['http://127.0.0.1:8000', 'http://127.0.0.1:8000/v1']);

    $candidates = collect((new LocalDiscovery)->candidates())->map(fn ($endpoint) => $endpoint->base());

    expect($candidates->filter(fn ($base) => $base === 'http://127.0.0.1:8000/v1'))->toHaveCount(1);
});
