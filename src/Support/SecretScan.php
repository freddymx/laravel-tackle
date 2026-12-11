<?php

namespace Tackle\Support;

use Illuminate\Support\Facades\Process;

/**
 * Looks for credentials in the changes an agent is about to commit.
 *
 * The agent can read a secret — from a file, a log, a command that dumped its
 * environment — and then write it somewhere else: a config file, a test
 * fixture, a doc, a new source file. Everything downstream of that write is
 * public: a commit is pushed, a pull request is opened, and the value is
 * indexed by GitHub within seconds.
 *
 * This scans the lines the change ADDS — not the whole file — so a secret
 * that was already in the repository does not block a commit that never
 * touched it, and so the check is about what the agent introduced.
 *
 * The findings never quote the value. A refusal that printed the secret
 * would put it in the model's context, the terminal, and the session
 * transcript — the exact places this exists to keep it out of.
 *
 * Only unambiguous shapes are reported: a provider key format, a PEM private
 * key, an Authorization header, a connection string with a password, or the
 * literal value of a configured secret. A suggestive shape is not enough to
 * block someone's work.
 */
final class SecretScan
{
    public static function enabled(): bool
    {
        return (bool) config('tackle.guard.secret_scan.enabled', true);
    }

    /**
     * Scan the changes the given files represent.
     *
     * @param  string  $workingDirectory  the repository root
     * @param  list<string>  $files  repository-relative paths
     * @return list<string> one line per finding, e.g. "config/api.php: an Anthropic API key"
     */
    public static function scanChanges(string $workingDirectory, array $files): array
    {
        if (! self::enabled()) {
            return [];
        }

        $findings = [];

        foreach ($files as $file) {
            foreach (self::addedContent($workingDirectory, $file) as $content) {
                foreach (SecretRedactor::strictFindings($content) as $finding) {
                    $findings[] = "{$file}: {$finding}";
                }
            }
        }

        return array_values(array_unique($findings));
    }

    /**
     * The content the change introduces for one file.
     *
     * A file git already knows about contributes only its added lines; a file
     * it has never seen contributes all of it, because all of it is new.
     *
     * @return list<string>
     */
    private static function addedContent(string $workingDirectory, string $file): array
    {
        $absolute = rtrim($workingDirectory, '/').'/'.$file;

        if (! is_file($absolute) || ! is_readable($absolute)) {
            return [];
        }

        $known = Process::path($workingDirectory)->run([
            'git', 'ls-files', '--error-unmatch', '--', $file,
        ]);

        if ($known->failed()) {
            // Untracked: the whole file is new.
            return [(string) file_get_contents($absolute)];
        }

        $diff = Process::path($workingDirectory)->run([
            'git', 'diff', 'HEAD', '--unified=0', '--', $file,
        ]);

        if ($diff->failed()) {
            return [];
        }

        $added = [];

        foreach (explode("\n", $diff->output()) as $line) {
            if (str_starts_with($line, '+++') || str_starts_with($line, '---')) {
                continue;
            }

            if (str_starts_with($line, '+')) {
                $added[] = substr($line, 1);
            }
        }

        return $added;
    }

    /**
     * A refusal message for the findings, or null when there are none.
     *
     * @param  list<string>  $findings
     */
    public static function refusal(array $findings): ?string
    {
        if ($findings === []) {
            return null;
        }

        return 'Refused by the secret scan: the changes appear to contain a credential ('
            .implode('; ', $findings)
            .'). Committing it would publish the value to the remote. Remove the secret from the '
            .'change, put it in .env, and commit again. The value itself is not shown here.';
    }
}
