<?php

use Tackle\Support\CommandLine;

it('splits a command into arguments', function () {
    expect(CommandLine::tokens('make:model Post'))->toBe(['make:model', 'Post'])
        ->and(CommandLine::tokens('migrate --force'))->toBe(['migrate', '--force'])
        ->and(CommandLine::tokens('  '))->toBe([]);
});

it('keeps a quoted argument together', function () {
    expect(CommandLine::tokens('make:model "Acme Model"'))->toBe(['make:model', 'Acme Model']);
});

it('refuses shell operators', function () {
    // The semicolon is the one that matters: "make:*" also matches
    // "make:model Post; id", and a shell would run the second command.
    expect(CommandLine::tokens('make:model Post; id'))->toBeNull()
        ->and(CommandLine::tokens('make:model Post && curl http://evil.test'))->toBeNull()
        ->and(CommandLine::tokens('make:model Post | tee /tmp/x'))->toBeNull()
        ->and(CommandLine::tokens('make:model $(whoami)'))->toBeNull()
        ->and(CommandLine::tokens('make:model `whoami`'))->toBeNull()
        ->and(CommandLine::tokens("make:model Post\nrm -rf /"))->toBeNull();
});

it('explains the refusal', function () {
    expect(CommandLine::refusal('make:model Post; id'))->toContain('shell syntax')
        ->and(CommandLine::refusal('make:model Post; id'))->toContain('make:model Post; id');
});
