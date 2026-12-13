<?php

use Illuminate\Http\Client\ConnectionException;

beforeEach(function () {
    config()->set('tackle.local.endpoints', []);
    config()->set('tackle.local.hosts', []);
    config()->set('tackle.local.ports', []);
    config()->set('tackle.provider', 'anthropic');
    config()->set('ai.providers.anthropic', ['url' => 'https://api.anthropic.com/v1']);
});

it('finds a local server and says what it serves', function () {
    config()->set('tackle.local.endpoints', ['http://127.0.0.1:8000']);

    Http::fake([
        '127.0.0.1:8000/v1/models' => Http::response(['data' => [['id' => 'qwen3-8b', 'max_model_len' => 32768]]], 200),
        '*' => Http::response(['choices' => [['message' => ['tool_calls' => [['id' => '1']]]]]], 200),
    ]);

    $this->artisan('tackle:local')
        ->expectsOutputToContain('http://127.0.0.1:8000/v1')
        ->expectsOutputToContain('qwen3-8b')
        ->assertSuccessful();
});

it('prints the configuration that selects the server', function () {
    config()->set('tackle.local.endpoints', ['http://127.0.0.1:8000']);

    Http::fake([
        '127.0.0.1:8000/v1/models' => Http::response(['data' => [['id' => 'qwen3-8b', 'max_model_len' => 32768]]], 200),
        '*' => Http::response(['choices' => [['message' => ['tool_calls' => [['id' => '1']]]]]], 200),
    ]);

    $this->artisan('tackle:local')
        ->expectsOutputToContain('AI_CODE_PROVIDER=openai-compatible')
        ->expectsOutputToContain('OPENAI_COMPATIBLE_URL=http://127.0.0.1:8000/v1')
        ->expectsOutputToContain('AI_CODE_MODEL=qwen3-8b')
        // The window the server reported, in characters.
        ->expectsOutputToContain('AI_CODE_LOCAL_CONTEXT=131072')
        ->assertSuccessful();
});

it('writes the configuration when it is asked to', function () {
    $path = sys_get_temp_dir().'/tackle-local-'.uniqid().'.env';
    file_put_contents($path, "APP_NAME=Tackle\n");

    config()->set('tackle.local.endpoints', ['http://127.0.0.1:8000']);
    config()->set('tackle.local.env_path', $path);

    Http::fake([
        '127.0.0.1:8000/v1/models' => Http::response(['data' => [['id' => 'qwen3-8b']]], 200),
        '*' => Http::response(['choices' => [['message' => ['tool_calls' => [['id' => '1']]]]]], 200),
    ]);

    $this->artisan('tackle:local', ['--write' => true])->assertSuccessful();

    expect(file_get_contents($path))->toContain('AI_CODE_PROVIDER=openai-compatible')
        ->and(file_get_contents($path))->toContain('OPENAI_COMPATIBLE_URL=http://127.0.0.1:8000/v1')
        ->and(file_get_contents($path))->toContain('AI_CODE_MODEL=qwen3-8b')
        ->and(file_get_contents($path))->toContain('APP_NAME=Tackle');

    @unlink($path);
});

it('uses the server it is given without looking for one', function () {
    Http::fake(['*' => Http::response(['choices' => [['message' => ['content' => 'hi']]]], 200)]);

    $this->artisan('tackle:local', ['--url' => 'http://127.0.0.1:9000', '--model' => 'my-model'])
        ->expectsOutputToContain('OPENAI_COMPATIBLE_URL=http://127.0.0.1:9000/v1')
        ->expectsOutputToContain('AI_CODE_MODEL=my-model')
        ->assertSuccessful();
});

it('says so when nothing answers', function () {
    Http::fake(fn () => throw new ConnectionException('Connection refused'));

    $this->artisan('tackle:local')
        ->expectsOutputToContain('No local AI server answered')
        ->assertFailed();
});

it('reports a server with no model loaded', function () {
    config()->set('tackle.local.endpoints', ['http://127.0.0.1:8000']);

    Http::fake(['*' => Http::response(['data' => []], 200)]);

    $this->artisan('tackle:local')
        ->expectsOutputToContain('no model loaded')
        ->assertFailed();
});

it('changes nothing when it is only asked to check', function () {
    $path = sys_get_temp_dir().'/tackle-local-'.uniqid().'.env';
    file_put_contents($path, "APP_NAME=Tackle\n");

    config()->set('tackle.local.endpoints', ['http://127.0.0.1:8000']);
    config()->set('tackle.local.env_path', $path);

    Http::fake(['*' => Http::response(['data' => [['id' => 'qwen3-8b']]], 200)]);

    $this->artisan('tackle:local', ['--check' => true])->assertSuccessful();

    expect(file_get_contents($path))->toBe("APP_NAME=Tackle\n");

    @unlink($path);
});
