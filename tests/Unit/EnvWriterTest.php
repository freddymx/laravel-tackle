<?php

use Tackle\Support\EnvWriter;

it('writes a key that is not there yet', function () {
    $path = sys_get_temp_dir().'/tackle-env-'.uniqid().'.env';
    file_put_contents($path, "APP_NAME=Tackle\n");

    (new EnvWriter)->set($path, ['AI_CODE_PROVIDER' => 'openai-compatible']);

    expect(file_get_contents($path))->toBe("APP_NAME=Tackle\nAI_CODE_PROVIDER=openai-compatible\n");

    @unlink($path);
});

it('replaces a key that is already there and leaves the rest alone', function () {
    $path = sys_get_temp_dir().'/tackle-env-'.uniqid().'.env';
    file_put_contents($path, "APP_NAME=Tackle\nAI_CODE_MODEL=claude-sonnet-4-6\nDB_HOST=127.0.0.1\n");

    (new EnvWriter)->set($path, ['AI_CODE_MODEL' => 'qwen3-8b']);

    expect(file_get_contents($path))->toBe("APP_NAME=Tackle\nAI_CODE_MODEL=qwen3-8b\nDB_HOST=127.0.0.1\n");

    @unlink($path);
});

it('keeps comments and blank lines', function () {
    $path = sys_get_temp_dir().'/tackle-env-'.uniqid().'.env';
    file_put_contents($path, "# a comment\nAPP_NAME=Tackle\n\n");

    (new EnvWriter)->set($path, ['AI_CODE_MODEL' => 'qwen3-8b']);

    expect(file_get_contents($path))->toContain('# a comment')
        ->and(file_get_contents($path))->toContain('AI_CODE_MODEL=qwen3-8b');

    @unlink($path);
});

it('does not write the same key twice', function () {
    $path = sys_get_temp_dir().'/tackle-env-'.uniqid().'.env';
    file_put_contents($path, "APP_NAME=Tackle\n");

    $writer = new EnvWriter;
    $writer->set($path, ['AI_CODE_MODEL' => 'qwen3-8b']);
    $writer->set($path, ['AI_CODE_MODEL' => 'llama-3.3-70b']);

    expect(substr_count((string) file_get_contents($path), 'AI_CODE_MODEL='))->toBe(1)
        ->and(file_get_contents($path))->toContain('AI_CODE_MODEL=llama-3.3-70b');

    @unlink($path);
});

it('creates the file when there is none', function () {
    $path = sys_get_temp_dir().'/tackle-env-'.uniqid().'.env';

    (new EnvWriter)->set($path, ['AI_CODE_MODEL' => 'qwen3-8b']);

    expect(file_get_contents($path))->toContain('AI_CODE_MODEL=qwen3-8b');

    @unlink($path);
});
