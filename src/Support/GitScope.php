<?php

namespace Tackle\Support;

use Illuminate\Support\Facades\Process;

/**
 * The set of files a git operation is allowed to touch.
 *
 * Two flows used to stage everything: git add -A before committing a
 * resolved merge (ai:respond) and git add -A before committing a heal.
 * Both quietly sweep in whatever else happened to be in the tree — an
 * untracked .env, a credential file, a build artefact — and push it.
 *
 * This narrows the scope to the files that actually changed, minus anything
 * the path guard protects. A merge in progress still commits the whole index
 * (git refuses a partial commit during a merge), so the staging step is
 * where the scoping has to happen — and the result is verified afterwards.
 */
final class GitScope
{
    /**
     * Paths that must never be staged, whatever the configuration says.
     *
     * The protected_paths globs cover what is INSIDE these directories;
     * the directory itself (a symlink to vendor, say) is matched here.
     *
     * @var list<string>
     */
    private const NEVER_COMMIT = [
        '.git',
        'vendor',
        'node_modules',
        'storage',
        'bootstrap/cache',
    ];

    /**
     * Repository-relative paths with pending changes, tracked and untracked.
     *
     * @return list<string>
     */
    public static function changedFiles(string $workingDirectory): array
    {
        $result = Process::path($workingDirectory)->run([
            'git', 'status', '--porcelain', '--untracked-files=all',
        ]);

        if ($result->failed()) {
            return [];
        }

        $files = [];

        foreach (explode("\n", $result->output()) as $line) {
            if (strlen($line) < 4) {
                continue;
            }

            $path = trim(substr($line, 3));

            // A rename is reported as "old -> new"; both ends are needed to
            // stage it (the old path for the deletion, the new for the add).
            if (str_contains($path, ' -> ')) {
                [$old, $new] = explode(' -> ', $path, 2);

                foreach ([trim($old, '"'), trim($new, '"')] as $part) {
                    if ($part !== '') {
                        $files[] = $part;
                    }
                }

                continue;
            }

            $path = trim($path, '"');

            if ($path !== '') {
                $files[] = $path;
            }
        }

        return array_values(array_unique($files));
    }

    /**
     * The paths currently staged for the next commit.
     *
     * @return list<string>
     */
    public static function stagedFiles(string $workingDirectory): array
    {
        $result = Process::path($workingDirectory)->run([
            'git', 'diff', '--cached', '--name-only',
        ]);

        if ($result->failed()) {
            return [];
        }

        return array_values(array_filter(array_map('trim', explode("\n", $result->output()))));
    }

    /**
     * Drop the files that must never be staged.
     *
     * @param  list<string>  $files
     * @return list<string>
     */
    public static function withoutProtected(array $files): array
    {
        $guard = app(PathGuard::class);

        return array_values(array_filter($files, function (string $file) use ($guard): bool {
            if ($guard->isProtected($file)) {
                return false;
            }

            foreach (self::NEVER_COMMIT as $denied) {
                if ($file === $denied || str_starts_with($file, $denied.'/')) {
                    return false;
                }
            }

            // The environment file is refused by the path guard too, but a
            // repository that weakened that configuration should still not
            // have its .env committed by an agent.
            return ! preg_match('#(^|/)\.env(\..*)?$#', $file);
        }));
    }
}
