<?php

use Illuminate\Support\Facades\Process;
use Laravel\Ai\Tools\Request;
use Tackle\Support\CommandGuard;
use Tackle\Support\DestructiveCommand;
use Tackle\Support\PathGuard;
use Tackle\Support\PermissionStore;
use Tackle\Tests\Fakes\FakeInteraction;
use Tackle\Tools\RunArtisan;
use Tackle\Tools\RunShell;

function destructiveShellTool(FakeInteraction $interaction): RunShell
{
    return new RunShell(app(PathGuard::class), new CommandGuard, $interaction);
}

// ---------------------------------------------------------------------------
// What counts as destructive
// ---------------------------------------------------------------------------

it('recognises a destructive command', function (string $command) {
    expect(DestructiveCommand::matches($command, new CommandGuard))->toBeTrue();
})->with([
    'rm -rf /',
    'rm -rf build',
    'rm -r storage/framework/cache',
    'sudo rm -rf /',
    'sudo -u www rm -rf /',
    'xargs rm -rf',
    'env FOO=1 rm -rf /',
    'sh -c \'rm -rf /\'',
    'dd if=/dev/zero of=/dev/sda',
    'mkfs.ext4 /dev/sda1',
    'shred -u secrets.txt',
    'truncate -s 0 app/Post.php',
    'chmod -R 777 .',
    'chown -R www .',
    'git reset --hard HEAD~1',
    'git clean -fd',
    'git restore .',
    'git checkout -- .',
    'git checkout .',
    'git push --force origin main',
    'git push origin main --force',
    'git push --delete origin feature',
    'git branch -D feature',
    'git stash drop',
    'git stash clear',
    'git worktree remove ../old',
    'find . -delete',
    'echo $(rm -rf /)',
    'rm -rf build && echo done',
    'find . -name "*.log" -exec rm {} \;',
]);

it('leaves ordinary work alone', function (string $command) {
    expect(DestructiveCommand::matches($command, new CommandGuard))->toBeFalse();
})->with([
    'ls -la',
    'git status',
    'git diff',
    'git checkout feature-branch',
    'git checkout -b feature',
    'git commit -m "fix the thing"',
    'mv old.txt new.txt',
    'sed -i s/a/b/ file.txt',
    'echo "rm -rf is dangerous"',
    'grep -r "rm -rf" .',
    'npm run build',
    'php artisan make:model Post',
    'php artisan migrate',
    'php artisan route:list',
]);

it('treats a destructive artisan command as destructive however it is run', function (string $command) {
    config()->set('tackle.artisan_destructive', ['migrate:fresh', 'db:wipe']);

    expect(DestructiveCommand::matches($command, new CommandGuard))->toBeTrue();
})->with([
    'php artisan migrate:fresh',
    'php artisan db:wipe',
    './artisan migrate:fresh',
    'sudo php artisan db:wipe',
]);

// ---------------------------------------------------------------------------
// The gate
// ---------------------------------------------------------------------------

it('refuses a destructive shell command when nobody can confirm it', function () {
    Process::fake();
    config()->set('tackle.shell', 'yolo');

    $result = destructiveShellTool(new FakeInteraction(interactive: false))
        ->handle(new Request(['command' => 'rm -rf /']));

    expect($result)->toContain('destructive')
        ->toContain('no interactive user');

    Process::assertNothingRan();
});

it('refuses a destructive command in yolo mode', function () {
    Process::fake();
    config()->set('tackle.shell', 'yolo');

    $result = destructiveShellTool(new FakeInteraction(interactive: false))
        ->handle(new Request(['command' => 'git reset --hard HEAD~1']));

    expect($result)->toContain('destructive');

    Process::assertNothingRan();
});

it('refuses a destructive command the allowlist permits but nobody can confirm', function () {
    Process::fake();
    config()->set('tackle.shell', 'allowlist');
    config()->set('tackle.shell_allowlist', ['rm *']);

    $result = destructiveShellTool(new FakeInteraction(interactive: false))
        ->handle(new Request(['command' => 'rm -rf build']));

    expect($result)->toContain('destructive');

    Process::assertNothingRan();
});

it('refuses a destructive artisan command run through the shell', function () {
    Process::fake();
    config()->set('tackle.shell', 'yolo');
    config()->set('tackle.artisan_destructive', ['db:wipe']);

    $result = destructiveShellTool(new FakeInteraction(interactive: false))
        ->handle(new Request(['command' => 'php artisan db:wipe']));

    expect($result)->toContain('destructive');

    Process::assertNothingRan();
});

it('runs a destructive command once a human confirms it', function () {
    Process::fake(['*' => Process::result("gone\n")]);
    config()->set('tackle.shell', 'yolo');

    $interaction = new FakeInteraction(answer: true);

    $result = destructiveShellTool($interaction)->handle(new Request(['command' => 'rm -rf /tmp/x']));

    expect($result)->toContain('gone')
        ->and($interaction->asked[0])->toContain('Destructive')
        ->and($interaction->asked[0])->toContain('rm -rf /tmp/x');
});

it('does not run a destructive command the user denied', function () {
    Process::fake();
    config()->set('tackle.shell', 'yolo');

    $result = destructiveShellTool(new FakeInteraction(answer: false))
        ->handle(new Request(['command' => 'git reset --hard']));

    expect($result)->toContain('denied');

    Process::assertNothingRan();
});

it('never remembers a destructive command as always allowed', function () {
    Process::fake(['*' => Process::result("ok\n")]);
    config()->set('tackle.shell', 'approve');

    @unlink(config('tackle.workspace').'/.tackle/permissions.json');

    $interaction = new FakeInteraction(answer: true, remember: 'always');

    destructiveShellTool($interaction)->handle(new Request(['command' => 'rm -rf /tmp/x']));

    expect(app(PermissionStore::class)->allows('rm -rf /tmp/x'))->toBeFalse();

    @unlink(config('tackle.workspace').'/.tackle/permissions.json');
});

it('still remembers an ordinary command as always allowed', function () {
    Process::fake(['*' => Process::result("ok\n")]);
    config()->set('tackle.shell', 'approve');

    @unlink(config('tackle.workspace').'/.tackle/permissions.json');

    $interaction = new FakeInteraction(answer: true, remember: 'always');

    destructiveShellTool($interaction)->handle(new Request(['command' => 'npm run build']));

    expect(app(PermissionStore::class)->allows('npm run build'))->toBeTrue();

    @unlink(config('tackle.workspace').'/.tackle/permissions.json');
});

it('refuses a destructive artisan command when nobody can confirm it', function () {
    config()->set('tackle.artisan_destructive', ['migrate:fresh']);
    config()->set('tackle.artisan_allowlist', ['migrate:*']);

    $result = (new RunArtisan(app(PathGuard::class), new CommandGuard, new FakeInteraction(interactive: false)))
        ->handle(new Request(['command' => 'migrate:fresh']));

    expect($result)->toContain('destructive')
        ->toContain('no interactive user');
});

it('cancels a destructive artisan command the user denies', function () {
    config()->set('tackle.artisan_destructive', ['migrate:fresh']);
    config()->set('tackle.artisan_allowlist', ['migrate:*']);

    $result = (new RunArtisan(app(PathGuard::class), new CommandGuard, new FakeInteraction(answer: false)))
        ->handle(new Request(['command' => 'migrate:fresh']));

    expect($result)->toBe('Cancelled by user.');
});
