<?php

use Laravel\Ai\Tools\Request;
use Tackle\Support\CommandGuard;
use Tackle\Support\PathGuard;
use Tackle\Tools\Glob;
use Tackle\Tools\ReadFile;
use Tackle\Tools\RunArtisan;
use Tackle\Tools\RunShell;
use Tackle\Tools\SearchCode;

it('refuses a path that climbs out of the workspace', function () {
    $guard = app(PathGuard::class);

    expect($guard->checkWrite('../escaped.txt'))->toContain('outside the workspace')
        ->and($guard->checkWrite('app/../../escaped.txt'))->toContain('outside the workspace')
        ->and($guard->checkRead('..'))->toContain('outside the workspace');
});

it('refuses a protected path whatever its case', function () {
    $guard = app(PathGuard::class);

    // macOS and Windows have case-insensitive filesystems: .ENV is .env.
    expect($guard->checkRead('.ENV'))->toContain('protected pattern')
        ->and($guard->checkWrite('.Env.Local'))->toContain('protected pattern')
        ->and($guard->checkWrite('storage/logs/laravel.log'))->toContain('protected pattern')
        ->and($guard->checkWrite('bootstrap/cache/services.php'))->toContain('protected pattern');
});

it('refuses to search outside the workspace', function () {
    $result = (new SearchCode(app(PathGuard::class)))->handle(new Request([
        'query' => 'root',
        'path' => '../',
    ]));

    expect($result)->toContain('outside the workspace');
});

it('refuses to list files outside the workspace', function () {
    $result = (new Glob(app(PathGuard::class)))->handle(new Request([
        'pattern' => '../../../etc/host*',
    ]));

    expect($result)->toContain('may not contain');
});

it('refuses an artisan command that carries shell syntax', function () {
    config()->set('tackle.artisan_allowlist', ['make:*']);

    $result = (new RunArtisan(app(PathGuard::class), new CommandGuard))
        ->handle(new Request(['command' => 'make:model Post; id']));

    expect($result)->toContain('shell syntax')
        ->and($result)->not->toContain('created successfully');
});

it('allows an ordinary artisan command through the same allowlist', function () {
    config()->set('tackle.artisan_allowlist', ['make:*']);

    $result = (new RunArtisan(app(PathGuard::class), new CommandGuard))
        ->handle(new Request(['command' => 'make:model Post']));

    // The command runs; the point is that it was not refused as shell syntax.
    expect($result)->not->toContain('shell syntax');
});

it('checks every part of a shell command, not just the whole string', function () {
    config()->set('tackle.shell', 'allowlist');
    config()->set('tackle.shell_allowlist', ['php artisan']);
    config()->set('tackle.artisan_allowlist', ['make:*', 'route:list']);
    config()->set('tackle.artisan_destructive', ['migrate:fresh']);

    $result = (new RunShell(app(PathGuard::class), new CommandGuard))
        ->handle(new Request(['command' => 'php artisan; php artisan migrate:fresh']));

    expect($result)->toContain('migrate:fresh');
});

it('refuses a package manager that would run project code', function () {
    config()->set('tackle.shell', 'allowlist');
    config()->set('tackle.shell_allowlist', ['npm', 'composer', 'npx']);

    $shell = new RunShell(app(PathGuard::class), new CommandGuard);

    expect((string) $shell->handle(new Request(['command' => 'npm exec -- node -e "x"'])))
        ->toContain('Refused')
        ->and((string) $shell->handle(new Request(['command' => 'composer run-script build'])))
        ->toContain('Refused')
        ->and((string) $shell->handle(new Request(['command' => 'npx cowsay hi'])))
        ->toContain('Refused');
});

it('does not let an allowlist entry widen into another command', function () {
    $guard = new CommandGuard;

    // "npm" may not become "npm-something-else".
    expect($guard->matches('npmfoo run', ['npm']))->toBeFalse()
        ->and($guard->matches('npm run build', ['npm']))->toBeTrue();
});

it('refuses a read of a file the workspace cannot leave', function () {
    $result = (new ReadFile(app(PathGuard::class)))->handle(new Request(['path' => '../etc/passwd']));

    expect($result)->toContain('outside the workspace');
});
