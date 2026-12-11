<?php

use Tackle\Support\SecretScan;

function makeScanRepo(): string
{
    $dir = sys_get_temp_dir().'/tackle-secret-scan-'.bin2hex(random_bytes(4));
    mkdir($dir);
    file_put_contents($dir.'/config.php', "<?php\n\nreturn ['key' => 'safe'];\n");
    shell_exec('git -C '.escapeshellarg($dir).' init -q . && git -C '.escapeshellarg($dir)
        .' add -A && git -C '.escapeshellarg($dir).' -c user.email=t@t -c user.name=t commit -qm init');

    return $dir;
}

it('finds a credential in the lines a change adds', function () {
    $dir = makeScanRepo();

    file_put_contents(
        $dir.'/config.php',
        "<?php\n\nreturn ['key' => 'sk-ant-api03-AAAAAAAAAAAAAAAAAAAAAAAA'];\n"
    );

    $findings = SecretScan::scanChanges($dir, ['config.php']);

    expect($findings)->toContain('config.php: an Anthropic API key');

    shell_exec('rm -rf '.escapeshellarg($dir));
});

it('ignores a credential that was already in the file', function () {
    $dir = makeScanRepo();

    file_put_contents(
        $dir.'/config.php',
        "<?php\n\n// sk-ant-api03-AAAAAAAAAAAAAAAAAAAAAAAA\nreturn ['key' => 'safe'];\n"
    );
    shell_exec('git -C '.escapeshellarg($dir).' add -A && git -C '.escapeshellarg($dir)
        .' -c user.email=t@t -c user.name=t commit -qm "add key"');

    // The change touches a different line; the credential was already there.
    file_put_contents(
        $dir.'/config.php',
        "<?php\n\n// sk-ant-api03-AAAAAAAAAAAAAAAAAAAAAAAA\nreturn ['key' => 'safe', 'tries' => 3];\n"
    );

    expect(SecretScan::scanChanges($dir, ['config.php']))->toBe([]);

    shell_exec('rm -rf '.escapeshellarg($dir));
});

it('flags a new file that carries a credential', function () {
    $dir = makeScanRepo();

    file_put_contents(
        $dir.'/new.php',
        "<?php\n\n\$key = 'ghp_aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';\n"
    );

    $findings = SecretScan::scanChanges($dir, ['new.php']);

    expect($findings)->not->toBeEmpty()
        ->and($findings[0])->toContain('new.php');

    shell_exec('rm -rf '.escapeshellarg($dir));
});

it('never quotes the value in the refusal', function () {
    $refusal = SecretScan::refusal(['config.php: an Anthropic API key']);

    expect($refusal)->toContain('Refused by the secret scan')
        ->and($refusal)->toContain('config.php')
        ->and($refusal)->not->toContain('sk-ant-api03');
});

it('returns no refusal when there is nothing to report', function () {
    expect(SecretScan::refusal([]))->toBeNull();
});

it('can be turned off', function () {
    config()->set('tackle.guard.secret_scan.enabled', false);

    expect(SecretScan::scanChanges('/tmp', ['anything.php']))->toBe([]);
});
