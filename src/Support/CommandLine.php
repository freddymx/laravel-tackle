<?php

namespace Tackle\Support;

/**
 * Turns a command line into argv tokens, or refuses it.
 *
 * RunArtisan used to hand its command to the shell as a string:
 *
 *     Process::run("php artisan {$command}")
 *
 * That makes the shell part of the command. The artisan allowlist is a list
 * of globs, and "make:*" matches "make:model Post; id" — so a command that
 * passed the allowlist could still run a second command after the semicolon,
 * with the agent's own privileges, past every other guard in the package.
 *
 * The fix is not a cleverer regex. It is to stop using the shell: split the
 * command into arguments, refuse anything that only means something to a
 * shell, and pass the arguments as an array. Then "make:model Post; id" is
 * three arguments, and the semicolon is an argument rather than an operator.
 */
final class CommandLine
{
    /**
     * The characters that are operators to a shell and nothing to a program.
     *
     * Built at runtime because one of them is a backtick, which is awkward
     * to carry through anything that also uses backticks.
     */
    private static function operators(): string
    {
        return ';|&$()<>'.chr(96)."\n\r";
    }

    /**
     * Split a command into argv tokens.
     *
     * @return list<string>|null null when the command uses shell syntax
     */
    public static function tokens(string $command): ?array
    {
        $tokens = [];
        $current = '';
        $started = false;
        $length = strlen($command);
        $i = 0;
        $operators = self::operators();

        while ($i < $length) {
            $char = $command[$i];

            if ($char === ' ' || $char === "\t") {
                if ($started) {
                    $tokens[] = $current;
                    $current = '';
                    $started = false;
                }

                $i++;

                continue;
            }

            if ($char === "'" || $char === '"') {
                $quote = $char;
                $i++;
                $started = true;

                while ($i < $length) {
                    if ($command[$i] === '\\' && $quote === '"' && $i + 1 < $length) {
                        $current .= $command[$i + 1];
                        $i += 2;

                        continue;
                    }

                    if ($command[$i] === $quote) {
                        $i++;

                        break;
                    }

                    $current .= $command[$i];
                    $i++;
                }

                continue;
            }

            if (str_contains($operators, $char)) {
                return null;
            }

            $current .= $char;
            $started = true;
            $i++;
        }

        if ($started) {
            $tokens[] = $current;
        }

        return $tokens;
    }

    /**
     * The refusal message for a command that uses shell syntax.
     */
    public static function refusal(string $command): string
    {
        return 'Refused: the command contains shell syntax. RunArtisan passes its arguments to '
            .'artisan directly, without a shell, so operators such as ; | & $ ( ) < > are not available. '
            .'Run the parts separately, or use RunShell (which is a shell, and is gated accordingly). '
            .'Command refused: '.trim($command);
    }
}
