<?php

namespace Tackle\Support;

/**
 * Decides whether a command destroys something that cannot be undone.
 *
 * The rule is one sentence: a destructive command needs a human at a
 * terminal. Not a policy that answers on its own — an auto-approving policy
 * is not a human. Not an "always allow" remembered from an earlier session.
 * Not a shell mode that says yolo.
 *
 * Why the bar is that high: the undo an agent reaches for when it thinks it
 * has broken something (git checkout -- ., git reset --hard, rm -rf) is
 * itself destructive to work nobody committed yet. An agent that can wipe a
 * working tree on its own judgement is one wrong inference away from
 * destroying the very thing it was asked to protect.
 *
 * Two lists feed the classification:
 *
 * - tackle.shell_destructive — commands that destroy files, working-tree
 *   state, history, or a remote branch.
 * - tackle.artisan_destructive — artisan commands that destroy a database.
 *   A destructive artisan command run through a shell is still destructive,
 *   so both lists are consulted.
 *
 * The command is not taken at face value. "sudo rm -rf /", "xargs rm -rf"
 * and "sh -c 'rm -rf /'" are all "rm -rf" wearing a hat, and a guard that
 * only recognises the bare form is a guard with a hole in it.
 */
final class DestructiveCommand
{
    /**
     * Tokens that stand in front of a command without changing what runs.
     *
     * @var list<string>
     */
    private const WRAPPERS = [
        'sudo', 'doas', 'nohup', 'time', 'command', 'builtin', 'exec',
        'xargs', 'env', 'watch', 'nice', 'stdbuf', 'setsid',
    ];

    /**
     * Wrapper flags that take a value, so the value is not mistaken for the
     * command. "sudo -u www rm -rf /" is still "rm -rf /".
     *
     * @var list<string>
     */
    private const WRAPPER_FLAGS_WITH_VALUE = [
        '-u', '-g', '-p', '-C', '-h', '-r', '-t', '-U',
        '--user', '--group', '--prompt',
        '-I', '-i', '-S', '-E', '-L', '-n', '-P', '-s',
    ];

    /**
     * Shells that run a program handed to them as a quoted argument.
     *
     * @var list<string>
     */
    private const SHELL_WRAPPERS = ['sh', 'bash', 'zsh', 'fish', 'ksh', 'eval'];

    /**
     * Whether the command is destructive.
     */
    public static function matches(string $command, CommandGuard $guard): bool
    {
        $command = trim($command);

        if ($command === '') {
            return false;
        }

        $shell = $guard->resolveList(config('tackle.shell_destructive', []));
        $artisan = $guard->resolveList(config('tackle.artisan_destructive', []));

        if ($shell === [] && $artisan === []) {
            return false;
        }

        foreach (self::candidates($command) as $candidate) {
            if ($shell !== [] && $guard->matches($candidate, $shell)) {
                return true;
            }

            if ($artisan !== [] && self::matchesArtisan($candidate, $artisan, $guard)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Every way the command could be read as a destructive one.
     *
     * The command itself, each command that starts inside it, and the
     * program a shell is asked to run on our behalf.
     *
     * @return list<string>
     */
    private static function candidates(string $command): array
    {
        $candidates = [$command];

        foreach (self::invocations($command) as $invocation) {
            $candidates[] = $invocation;
        }

        foreach (self::quotedPrograms($command) as $program) {
            $candidates[] = $program;
        }

        return array_values(array_unique(array_filter(
            array_map('trim', $candidates),
            fn (string $candidate): bool => $candidate !== '',
        )));
    }

    /**
     * The commands that start inside a command line.
     *
     * A command line holds more than one command: after a pipe, after a
     * semicolon, inside a substitution, behind a wrapper. Each is rebuilt
     * from where it starts to the end of its own part, so "sudo rm -rf /"
     * is examined as "rm -rf /".
     *
     * @return list<string>
     */
    private static function invocations(string $command): array
    {
        $invocations = [];

        foreach (self::parts($command) as $part) {
            $tokens = preg_split('/\s+/', trim($part)) ?: [];
            $tokens = array_values(array_filter($tokens, static fn ($token) => $token !== ''));

            $count = count($tokens);
            $position = 0;
            $expectingCommand = true;

            while ($position < $count) {
                $token = $tokens[$position];

                if ($expectingCommand) {
                    $invocations[] = implode(' ', array_slice($tokens, $position));

                    if (in_array(strtolower($token), self::WRAPPERS, true)) {
                        $position = self::skipWrapperFlags($tokens, $position + 1);

                        continue;
                    }

                    $expectingCommand = false;
                    $position++;

                    continue;
                }

                // "find . -exec rm -rf {} +" runs another command; so does
                // xargs, which the wrapper list already covers.
                if (in_array($token, ['-exec', '-execdir'], true)) {
                    $expectingCommand = true;
                }

                $position++;
            }
        }

        return $invocations;
    }

    /**
     * Skip the options a wrapper was given, so the command behind them is
     * what gets examined.
     *
     * @param  list<string>  $tokens
     */
    private static function skipWrapperFlags(array $tokens, int $position): int
    {
        $count = count($tokens);

        while ($position < $count) {
            $token = $tokens[$position];

            $isOption = str_starts_with($token, '-');

            // "env FOO=bar rm -rf /" — the assignment is not the command.
            $isAssignment = (bool) preg_match('/^[A-Za-z_][A-Za-z0-9_]*=/', $token);

            if (! $isOption && ! $isAssignment) {
                break;
            }

            $position++;

            if ($isOption && in_array($token, self::WRAPPER_FLAGS_WITH_VALUE, true) && $position < $count) {
                $position++;
            }
        }

        return $position;
    }

    /**
     * The programs a shell is asked to run for us.
     *
     * "sh -c 'rm -rf /'" hands the real command over as a quoted string. The
     * quotes are only read when a shell is what is being run — otherwise a
     * file that merely mentions the words would be mistaken for a command.
     *
     * @return list<string>
     */
    private static function quotedPrograms(string $command): array
    {
        $programs = [];

        foreach (self::parts($command) as $part) {
            $tokens = preg_split('/\s+/', trim($part)) ?: [];
            $first = strtolower(trim($tokens[0] ?? ''));

            if (! in_array($first, self::SHELL_WRAPPERS, true)) {
                continue;
            }

            preg_match_all('/\'([^\']*)\'|"([^"]*)"/', $part, $matches, PREG_SET_ORDER);

            foreach ($matches as $match) {
                $program = $match[1] !== '' ? $match[1] : ($match[2] ?? '');

                if ($program !== '') {
                    $programs[] = $program;
                }
            }
        }

        return $programs;
    }

    /**
     * The command line, split where one command ends and the next begins.
     *
     * @return list<string>
     */
    private static function parts(string $command): array
    {
        $parts = preg_split('/[;|&\n\r()]|`|\$\(/', $command) ?: [];

        return array_values(array_filter(
            array_map('trim', $parts),
            static fn (string $part): bool => $part !== '',
        ));
    }

    /**
     * Whether the candidate is a destructive artisan command.
     *
     * @param  list<string>  $patterns
     */
    private static function matchesArtisan(string $candidate, array $patterns, CommandGuard $guard): bool
    {
        if (! preg_match('#^(?:php\s+)?(?:\./)?artisan\s+(.+)$#i', $candidate, $match)) {
            return false;
        }

        return $guard->matches(trim($match[1]), $patterns);
    }
}
