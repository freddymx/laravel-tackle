<?php

use Tackle\Support\GitScope;

function makeScopeRepo(): string
{
    $dir = sys_get_temp_dir().'/tackle-git-scope-'.bin2hex(random_bytes(4));
    mkdir($dir);
    file_put_contents($dir.'/tracked.txt', "one\n");
    shell_exec('git -C '.escapeshellarg($dir).' init -q . && git -C '.escapeshellarg($dir)
        .' add -A && git -C '.escapeshellarg($dir).' -c user.email=t@t -c user.name=t commit -qm init');

    return $dir;
}

it('lists changed and untracked files', function () {
    $dir = makeScopeRepo();

    file_put_contents($dir.'/tracked.txt', "two\n");
    file_put_contents($dir.'/new.txt', "new\n");

    $files = GitScope::changedFiles($dir);

    expect($files)->toContain('tracked.txt')
        ->and($files)->toContain('new.txt');

    shell_exec('rm -rf '.escapeshellarg($dir));
});

it('lists the files staged for the next commit', function () {
    $dir = makeScopeRepo();

    file_put_contents($dir.'/tracked.txt', "two\n");
    shell_exec('git -C '.escapeshellarg($dir).' add tracked.txt');

    expect(GitScope::stagedFiles($dir))->toContain('tracked.txt');

    shell_exec('rm -rf '.escapeshellarg($dir));
});

it('drops the files that must never be staged', function () {
    $files = GitScope::withoutProtected([
        'app/Foo.php',
        '.env',
        '.env.testing',
        'config/services.php',
        'vendor/acme/package/src/Thing.php',
        'storage/logs/laravel.log',
        'bootstrap/cache/config.php',
        'node_modules/pkg/index.js',
    ]);

    expect($files)->toBe(['app/Foo.php', 'config/services.php']);
});
