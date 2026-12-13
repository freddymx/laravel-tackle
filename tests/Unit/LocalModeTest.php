<?php

use Tackle\Support\BudgetTracker;
use Tackle\Support\LocalMode;
use Tackle\Support\ProviderCredentials;

beforeEach(function () {
    config()->set('tackle.pricing.input_per_mtok', null);
    config()->set('tackle.pricing.output_per_mtok', null);
    config()->set('tackle.max_context_chars', 600000);
    config()->set('tackle.compaction.threshold_chars', 60000);
    config()->set('tackle.local.context_chars', null);
    config()->set('tackle.local.default_context_tokens', 16384);
    config()->set('tackle.local.timeout', 300);
});

it('notices a provider that runs on this machine', function () {
    config()->set('tackle.provider', 'openai-compatible');
    config()->set('ai.providers.openai-compatible', ['url' => 'http://127.0.0.1:8000/v1']);

    expect(LocalMode::active())->toBeTrue()
        ->and(LocalMode::providerUrl())->toBe('http://127.0.0.1:8000/v1');
});

it('notices a provider that runs on the local network', function () {
    config()->set('tackle.provider', 'openai-compatible');
    config()->set('ai.providers.openai-compatible', ['url' => 'http://100.103.128.28:13305/v1']);

    expect(LocalMode::active())->toBeTrue();
});

it('leaves a cloud provider alone', function () {
    config()->set('tackle.provider', 'anthropic');
    config()->set('ai.providers.anthropic', ['url' => 'https://api.anthropic.com/v1']);

    expect(LocalMode::active())->toBeFalse()
        ->and(LocalMode::providerUrl())->toBeNull();
});

it('prices a local model at zero', function () {
    config()->set('tackle.provider', 'openai-compatible');
    config()->set('ai.providers.openai-compatible', ['url' => 'http://127.0.0.1:8000/v1']);

    LocalMode::apply();

    expect(config('tackle.pricing.input_per_mtok'))->toBe(0.0)
        ->and(config('tackle.pricing.output_per_mtok'))->toBe(0.0);
});

it('keeps the pricing the application configured', function () {
    config()->set('tackle.provider', 'openai-compatible');
    config()->set('ai.providers.openai-compatible', ['url' => 'http://127.0.0.1:8000/v1']);
    config()->set('tackle.pricing.input_per_mtok', 3.0);

    LocalMode::apply();

    expect(config('tackle.pricing.input_per_mtok'))->toBe(3.0);
});

it('does not touch a cloud session', function () {
    config()->set('tackle.provider', 'anthropic');
    config()->set('ai.providers.anthropic', ['url' => 'https://api.anthropic.com/v1']);

    LocalMode::apply();

    expect(config('tackle.pricing.input_per_mtok'))->toBeNull()
        ->and(config('tackle.max_context_chars'))->toBe(600000);
});

it('caps the context at what the model can hold', function () {
    config()->set('tackle.provider', 'openai-compatible');
    config()->set('ai.providers.openai-compatible', ['url' => 'http://127.0.0.1:8000/v1']);
    config()->set('tackle.local.context_chars', 65536);

    LocalMode::apply();

    expect(config('tackle.max_context_chars'))->toBe(65536)
        ->and(config('tackle.compaction.threshold_chars'))->toBe(26214);
});

it('never raises a limit the application set', function () {
    config()->set('tackle.provider', 'openai-compatible');
    config()->set('ai.providers.openai-compatible', ['url' => 'http://127.0.0.1:8000/v1']);
    config()->set('tackle.local.context_chars', 65536);
    config()->set('tackle.max_context_chars', 30000);
    config()->set('tackle.compaction.threshold_chars', 5000);

    LocalMode::apply();

    expect(config('tackle.max_context_chars'))->toBe(30000)
        ->and(config('tackle.compaction.threshold_chars'))->toBe(5000);
});

it('falls back to a context a local model can hold', function () {
    config()->set('tackle.provider', 'openai-compatible');
    config()->set('ai.providers.openai-compatible', ['url' => 'http://127.0.0.1:8000/v1']);

    LocalMode::apply();

    expect(config('tackle.max_context_chars'))->toBe(65536);
});

it('reads the context window and the timeout', function () {
    config()->set('tackle.local.context_chars', 131072);
    config()->set('tackle.local.timeout', 600);

    expect(LocalMode::contextChars())->toBe(131072)
        ->and(LocalMode::timeout())->toBe(600);
});

it('asks a local server for no key', function () {
    config()->set('tackle.provider', 'openai-compatible');
    config()->set('ai.providers.openai-compatible', ['url' => 'http://127.0.0.1:8000/v1', 'key' => null]);

    expect(ProviderCredentials::missing())->toBeNull();
});

it('still asks a local provider whose driver needs a key for it', function () {
    config()->set('tackle.provider', 'anthropic');
    config()->set('ai.providers.anthropic', ['url' => 'http://127.0.0.1:8000/v1', 'key' => null]);

    expect(ProviderCredentials::missing())->toContain('no API key configured');
});

it('still asks a cloud provider for its key', function () {
    config()->set('tackle.provider', 'anthropic');
    config()->set('ai.providers.anthropic', ['url' => 'https://api.anthropic.com/v1', 'key' => null]);

    expect(ProviderCredentials::missing())->toContain('no API key configured');
});

it('does not charge a local session when the model changes', function () {
    config()->set('tackle.provider', 'openai-compatible');
    config()->set('ai.providers.openai-compatible', ['url' => 'http://127.0.0.1:8000/v1']);

    LocalMode::apply();

    // The tracker reads the pricing through the container, so it has to be
    // resolved the way the application resolves it.
    app()->forgetInstance(BudgetTracker::class);

    $tracker = app()->make(BudgetTracker::class);

    expect($tracker->rates())->toBe(['input' => 0.0, 'output' => 0.0])
        ->and($tracker->repriceFor('claude-opus-5'))->toBeFalse()
        ->and($tracker->rates())->toBe(['input' => 0.0, 'output' => 0.0]);
});
