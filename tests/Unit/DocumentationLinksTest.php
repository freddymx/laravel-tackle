<?php

/**
 * The README is the package's front door, and a link that goes nowhere is a
 * broken front door. Every relative link in it has to point at a file that is
 * actually in the repository.
 */
it('links only to files that exist in the repository', function () {
    $root = dirname(__DIR__, 2);
    $readme = file_get_contents($root.'/README.md');

    preg_match_all('/\]\((?<path>(?!https?:|mailto:|#)[^)]+)\)/', $readme, $markdown);
    preg_match_all('/(?:href|src)="(?<path>(?!https?:|mailto:|#)[^"]+)"/', $readme, $html);

    $paths = array_merge($markdown['path'], $html['path']);

    $missing = collect($paths)
        ->map(fn (string $path) => explode('#', $path, 2)[0])
        ->reject(fn (string $path) => $path === '')
        ->filter(fn (string $path) => ! file_exists($root.'/'.$path))
        ->unique()
        ->values()
        ->all();

    expect($missing)->toBe([]);
});
