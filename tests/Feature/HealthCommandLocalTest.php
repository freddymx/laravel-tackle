<?php

use Illuminate\Http\Client\ConnectionException;

beforeEach(function () {
    config()->set('tackle.local.endpoints', []);
    config()->set('tackle.local.hosts', []);
    config()->set('tackle.local.ports', []);
    config()->set('tackle.provider', 'openai-compatible');
    config()->set('ai.providers.openai-compatible', ['url' => 'http://127.0.0.1:8000/v1', 'key' => null]);
    config()->set('tackle.model', 'qwen3-8b');
});

it('reports a local provider without asking for a key', function () {
    Http::fake([
        '*' => Http::response(['data' => [['id' => 'qwen3-8b']]], 200),
    ]);

    $this->artisan('tackle:health')
        ->expectsOutputToContain('no API key needed')
        ->expectsOutputToContain('is a local server (http://127.0.0.1:8000/v1)')
        ->expectsOutputToContain('Local mode is on');
});

it('says when the local server is not answering', function () {
    Http::fake(fn () => throw new ConnectionException('Connection refused'));

    $this->artisan('tackle:health')
        ->expectsOutputToContain('is not answering');
});

it('says when the model is not loaded on the server', function () {
    Http::fake([
        '*' => Http::response(['data' => [['id' => 'some-other-model']]], 200),
    ]);

    $this->artisan('tackle:health')
        ->expectsOutputToContain('is not loaded on the local server')
        ->expectsOutputToContain('some-other-model');
});

it('says when the server has no model loaded', function () {
    Http::fake([
        '*' => Http::response(['data' => []], 200),
    ]);

    $this->artisan('tackle:health')
        ->expectsOutputToContain('has no model loaded');
});

it('lists the local servers when it is asked to look', function () {
    config()->set('tackle.local.endpoints', ['http://127.0.0.1:8000']);

    Http::fake([
        '*' => Http::response(['data' => [['id' => 'qwen3-8b']]], 200),
    ]);

    $this->artisan('tackle:health', ['--local' => true])
        ->expectsOutputToContain('http://127.0.0.1:8000/v1')
        ->expectsOutputToContain('qwen3-8b');
});

it('says when no local server answers', function () {
    Http::fake(fn () => throw new ConnectionException('Connection refused'));

    $this->artisan('tackle:health', ['--local' => true])
        ->expectsOutputToContain('No local AI server answered');
});
