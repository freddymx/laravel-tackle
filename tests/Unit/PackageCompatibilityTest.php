<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\ServiceProvider;
use Tackle\Models\HealingLog;
use Tackle\Support\PermissionStore;
use Tackle\TackleServiceProvider;

/**
 * The public surface an application already depends on.
 *
 * This package is a fork. The point of a fork is that it can go its own way,
 * but the parts an application actually touches — the namespace, the command
 * names, the configuration keys, the table, the publish tags — must not move
 * under it. If one of these fails, an application that updates the package
 * breaks, and the change belongs in a major version with a migration note.
 *
 * So the compatibility promise is a test, not a promise in a README.
 */
it('keeps the namespace the application imports', function () {
    $composer = json_decode(file_get_contents(dirname(__DIR__, 2).'/composer.json'), true);

    expect($composer['autoload']['psr-4'])->toHaveKey('Tackle\\')
        ->and(class_exists(TackleServiceProvider::class))->toBeTrue();
});

it('ships under its own package name', function () {
    $composer = json_decode(file_get_contents(dirname(__DIR__, 2).'/composer.json'), true);

    expect($composer['name'])->toBe('freddymx/laravel-tackle')
        ->and($composer['license'])->toBe('MIT');
});

it('keeps every artisan command it registered before', function () {
    $commands = array_keys(Artisan::all());

    foreach ([
        'ai:code', 'ai:run', 'ai:fix', 'ai:review', 'ai:onboard', 'ai:upgrade',
        'ai:eval', 'ai:explain', 'ai:test', 'ai:respond',
        'tackle:agent', 'tackle:eval', 'tackle:healing-log', 'tackle:health',
        'tackle:init', 'tackle:install', 'tackle:local', 'tackle:map', 'tackle:mcp',
        'tackle:prune', 'tackle:replay', 'tackle:tool',
    ] as $command) {
        expect($commands)->toContain($command);
    }
});

it('keeps the configuration under the same root key', function () {
    expect(config('tackle'))->toBeArray();

    foreach ([
        'shell', 'shell_allowlist', 'shell_destructive', 'artisan_allowlist',
        'artisan_destructive', 'protected_paths', 'database', 'guard',
        'healing', 'nightwatch', 'install', 'mcp', 'github', 'sentry',
        'worktree', 'budget_usd', 'max_steps', 'model', 'provider', 'local',
    ] as $key) {
        expect(config("tackle.{$key}"))->not->toBeNull();
    }
});

it('resolves the local provider settings to real paths', function () {
    expect(config('tackle.local.env_path'))->toEndWith('/.env')
        ->and(config('tackle.local.timeout'))->toBe(300)
        ->and(config('tackle.local.ports'))->toContain(8000);
});

it('keeps the publish tags an application already points at', function () {
    expect(ServiceProvider::pathsToPublish(TackleServiceProvider::class, 'tackle-config'))->not->toBeEmpty()
        ->and(ServiceProvider::pathsToPublish(TackleServiceProvider::class, 'tackle-migrations'))->not->toBeEmpty()
        ->and(ServiceProvider::pathsToPublish(TackleServiceProvider::class, 'tackle-stubs'))->not->toBeEmpty();
});

it('keeps the table the healing log lives in', function () {
    expect((new HealingLog)->getTable())->toBe('tackle_healing_log');
});

it('keeps the file the remembered permissions live in', function () {
    $store = app(PermissionStore::class);

    $path = (new ReflectionMethod($store, 'path'))->invoke($store);

    expect($path)->toEndWith('/.tackle/permissions.json');
});

it('keeps the protected paths the framework executes in', function () {
    expect(config('tackle.protected_paths'))->toContain('bootstrap/cache/*')
        ->and(config('tackle.protected_paths'))->toContain('.env');
});
