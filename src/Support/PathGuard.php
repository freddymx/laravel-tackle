<?php

namespace Tackle\Support;

class PathGuard
{
    private string $configuredWorkspace;

    /** @var list<string> */
    private array $protectedPatterns;

    public function __construct(?string $workspace = null)
    {
        $raw = $workspace ?? config('tackle.workspace') ?? base_path();
        $this->configuredWorkspace = rtrim(
            (is_dir($raw) ? (realpath($raw) ?: $raw) : $raw),
            DIRECTORY_SEPARATOR
        );

        $this->protectedPatterns = config('tackle.protected_paths', [
            '.env', '.env.*', 'storage/*', 'vendor/*', '.git/*', 'bootstrap/cache/*',
        ]);
    }

    /**
     * Returns null if the path is allowed to be read.
     * Returns a refusal message string if it is not.
     */
    public function checkRead(string $path): ?string
    {
        return $this->check($path);
    }

    /**
     * Returns null if the path is allowed to be written.
     * Returns a refusal message string if it is not.
     */
    public function checkWrite(string $path): ?string
    {
        return $this->check($path);
    }

    private function check(string $path): ?string
    {
        if (trim($path) === '') {
            return 'No path was provided.';
        }

        $ws = $this->workspace();

        // Normalise before checking. A path that leaves the workspace has to
        // be caught even when the file it names does not exist yet, because
        // writing it is what creates it — and "../x" is not a path that
        // realpath() can resolve.
        $absolute = str_starts_with($path, DIRECTORY_SEPARATOR)
            ? $path
            : $ws.DIRECTORY_SEPARATOR.$path;

        $normalised = $this->normalise($absolute);

        if (! str_starts_with($normalised, $ws.DIRECTORY_SEPARATOR)
            && $normalised !== $ws) {
            return "Path '{$path}' is outside the workspace root '{$ws}'.";
        }

        $resolved = $this->resolve($normalised);

        if ($resolved === null) {
            return "Path '{$path}' could not be resolved to a real location.";
        }

        // A normalised path can still point outside through a symlink.
        if (! str_starts_with($resolved, $ws.DIRECTORY_SEPARATOR)
            && $resolved !== $ws) {
            return "Path '{$path}' is outside the workspace root '{$ws}'.";
        }

        $relative = ltrim(
            substr($resolved, strlen($ws)),
            DIRECTORY_SEPARATOR
        );

        foreach ($this->protectedPatterns as $pattern) {
            if ($this->matches($pattern, $relative)) {
                return "Path '{$relative}' matches protected pattern '{$pattern}' and cannot be accessed.";
            }
        }

        return null;
    }

    /**
     * Resolve the . and .. segments in a path, lexically.
     *
     * realpath() only answers for paths that exist, and it answers by
     * following symlinks — neither of which helps with a file that is about
     * to be created. This is the arithmetic: ".." removes the segment
     * before it, and an absolute path can never climb above its root.
     */
    private function normalise(string $path): string
    {
        $absolute = str_starts_with($path, DIRECTORY_SEPARATOR);
        $out = [];

        foreach (explode(DIRECTORY_SEPARATOR, $path) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }

            if ($segment === '..') {
                if ($out !== [] && end($out) !== '..') {
                    array_pop($out);

                    continue;
                }

                if ($absolute) {
                    continue;
                }

                $out[] = '..';

                continue;
            }

            $out[] = $segment;
        }

        $result = implode(DIRECTORY_SEPARATOR, $out);

        return $absolute ? DIRECTORY_SEPARATOR.$result : $result;
    }

    /**
     * Whether a path matches a glob, ignoring case.
     *
     * The filesystem may not be case-sensitive (macOS, Windows), and a
     * credential file must not become readable because its name was typed in
     * a different case: .ENV is .env on those systems.
     */
    private function matches(string $pattern, string $path): bool
    {
        return fnmatch(strtolower($pattern), strtolower($path));
    }

    /**
     * Resolve a path that may not exist yet by walking up to the
     * nearest existing ancestor and joining the remaining segments.
     */
    private function resolve(string $path): ?string
    {
        // realpath() only works for existing paths.
        if (file_exists($path)) {
            return realpath($path) ?: null;
        }

        // Walk up to find the nearest existing ancestor, then canonicalise.
        $parts = explode(DIRECTORY_SEPARATOR, $path);
        $suffix = [];

        while (count($parts) > 1) {
            $candidate = implode(DIRECTORY_SEPARATOR, $parts);
            if (file_exists($candidate)) {
                $real = realpath($candidate);
                if ($real === false) {
                    return null;
                }

                return $real.(empty($suffix) ? '' : DIRECTORY_SEPARATOR.implode(DIRECTORY_SEPARATOR, array_reverse($suffix)));
            }
            $suffix[] = array_pop($parts);
        }

        return null;
    }

    public function workspace(): string
    {
        if (app()->bound(WorktreeManager::class) && app(WorktreeManager::class)->active()) {
            return app(WorktreeManager::class)->path();
        }

        return $this->configuredWorkspace;
    }

    /**
     * Whether a relative path matches any protected glob pattern.
     * Used by Glob / SearchCode to filter results.
     *
     * Matched the same way as check() — without FNM_PATHNAME, so `storage/*`
     * covers everything under storage/, not just its direct children. A path
     * that cannot be read must not be listed either.
     */
    public function isProtected(string $relativePath): bool
    {
        foreach ($this->protectedPatterns as $pattern) {
            if ($this->matches($pattern, $relativePath)) {
                return true;
            }
        }

        return false;
    }
}
