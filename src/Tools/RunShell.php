<?php

namespace Tackle\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Process;
use Laravel\Ai\Tools\Request;
use Tackle\Contracts\InteractionPolicy;
use Tackle\Support\CommandGuard;
use Tackle\Support\DestructiveCommand;
use Tackle\Support\PathGuard;
use Tackle\Support\PermissionStore;
use Tackle\Support\Utf8;

class RunShell extends AbstractTool
{
    public function __construct(
        private PathGuard $pathGuard,
        private CommandGuard $commandGuard,
        private ?InteractionPolicy $interaction = null,
    ) {}

    public function description(): string
    {
        return 'Run an arbitrary shell command. Behaviour is controlled by the shell config: off (refused), allowlist (only approved commands), approve (requires user confirmation each time), or yolo (unrestricted). Destructive commands (rm, git reset --hard, git push --force, ...) always need confirmation at a terminal, even in yolo mode, and are refused when nobody is there to confirm. Prefer RunArtisan, RunTests, or RunPint for Laravel-specific operations.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'command' => $schema->string()
                ->description('The shell command to execute.')
                ->required(),
        ];
    }

    public function handle(Request $request): string
    {
        $command = trim($this->arg($request, 'command', ''));

        if ($command === '') {
            return 'A non-empty command is required.';
        }

        $mode = $this->resolveShellMode();

        if ($mode === 'off') {
            return $this->refuseAll($command);
        }

        // The destructive gate applies in every mode that can run anything,
        // yolo included. "No prompts" means no prompts for ordinary
        // commands; a command that cannot be undone still needs a human —
        // and where there is no human, it is refused rather than run.
        return match ($mode) {
            'allowlist' => $this->runIfAllowed($command),
            'approve' => $this->runWithApproval($command),
            'yolo' => $this->runUnrestricted($command),
            default => "Unknown shell mode '{$mode}'. Check your tackle config.",
        };
    }

    /**
     * The gate every destructive command goes through.
     *
     * A human at a terminal is the requirement — not a policy that answers on
     * its own, and not an "always allow" from an earlier session. Returns
     * null when the command may proceed.
     */
    private function gateDestructive(string $command): ?string
    {
        foreach ($this->segments($command) as $segment) {
            if (! DestructiveCommand::matches($segment, $this->commandGuard)) {
                continue;
            }

            $interaction = $this->interaction();

            if (! $interaction->isInteractive()) {
                return "Refused: '{$segment}' is destructive — it destroys something that cannot be undone — "
                    .'and this session has no interactive user to confirm it. Destructive commands need a human '
                    .'at a terminal: run it yourself, or use an interactive session.';
            }

            $approved = $interaction->confirm(
                label: "⚠ Destructive: {$segment} — this cannot be undone. Proceed?",
                default: false,
                hint: $segment,
            );

            if (! $approved) {
                return "Cancelled: the user denied '{$segment}' — it is destructive and cannot be undone.";
            }
        }

        return null;
    }

    private function resolveShellMode(): string
    {
        $config = config('tackle.shell', 'approve');

        if (is_array($config)) {
            $env = app()->environment();

            return $config[$env] ?? $config['*'] ?? 'approve';
        }

        return $config;
    }

    private function refuseAll(string $command): string
    {
        return "Shell execution is disabled (shell=off). Command refused: '{$command}'. Use RunArtisan, RunTests, or RunPint instead.";
    }

    private function runIfAllowed(string $command): string
    {
        $allowlist = config('tackle.shell_allowlist', []);

        // Every part of the command has to be allowed on its own. "php artisan;
        // php artisan migrate:fresh" is two commands, and the second one is
        // the interesting one — checking only the whole string lets it past.
        foreach ($this->segments($command) as $segment) {
            if ($refusal = $this->commandGuard->check($segment, $allowlist)) {
                return $refusal;
            }

            if ($refusal = $this->checkArtisan($segment)) {
                return $refusal;
            }

            if ($refusal = $this->checkPackageScripts($segment)) {
                return $refusal;
            }
        }

        // Everything is allowlisted. Now check whether any part of it
        // destroys something: an allowlist entry is not permission to
        // destroy.
        if ($refusal = $this->gateDestructive($command)) {
            return $refusal;
        }

        return $this->execute($command);
    }

    /**
     * The command split on its shell operators.
     *
     * @return list<string>
     */
    private function segments(string $command): array
    {
        $parts = preg_split('/(?:\|\||&&|[;|&\n\r])/', $command) ?: [$command];

        return array_values(array_filter(
            array_map('trim', $parts),
            fn (string $part): bool => $part !== '',
        ));
    }

    /**
     * Package managers run project-defined code.
     *
     * `composer run-script`, `npm run`, `npx <anything>` execute whatever the
     * repository says to execute, with the application's environment — which
     * holds its credentials. The shell allowlist names the tool, not the
     * intent, so an entry of "npm" would otherwise permit "npm exec".
     *
     * In allowlist mode there is nobody to approve it, and a rule that only
     * applies when a human is watching is not a rule.
     */
    private function checkPackageScripts(string $command): ?string
    {
        if (! preg_match('/^\s*(?:[\w.\/-]*\/)?(composer|npm|npx|yarn|pnpm)\b\s*(\S+)?/i', $command, $match)) {
            return null;
        }

        $tool = strtolower($match[1]);
        $subcommand = strtolower($match[2] ?? '');

        if ($tool === 'npx') {
            return "Refused: 'npx' runs a package straight from the registry, which is arbitrary code "
                .'execution. Run the tool directly instead, or use an interactive session where each command is approved.';
        }

        $executes = [
            'composer' => ['run-script', 'run', 'exec'],
            'npm' => ['run', 'run-script', 'exec', 'install', 'ci', 'test', 'start'],
            'yarn' => ['run', 'install', 'add'],
            'pnpm' => ['run', 'install', 'add', 'exec'],
        ];

        if (in_array($subcommand, $executes[$tool] ?? [], true)) {
            return "Refused: '{$tool} {$subcommand}' executes project-defined code — a script from "
                .'composer.json or package.json — with the application\'s environment, including its credentials. '
                .'In allowlist mode there is nobody to approve it. Run the underlying command through RunShell '
                .'directly so it is visible, or use an interactive session.';
        }

        // composer install/update fire lifecycle scripts unless told not to.
        if ($tool === 'composer'
            && in_array($subcommand, ['install', 'update', 'require', 'remove'], true)
            && ! str_contains($command, '--no-scripts')) {
            return "Refused: 'composer {$subcommand}' runs lifecycle scripts (arbitrary PHP) unless --no-scripts "
                .'is passed. Re-run it with --no-scripts if only the dependency change is needed.';
        }

        return null;
    }

    /**
     * Hold an artisan invocation to the artisan allowlist, not just the shell
     * one.
     *
     * `php artisan` sits in the default shell_allowlist and is matched by
     * prefix, so `shell=allowlist` would otherwise run any artisan command
     * unattended — including the `migrate:fresh` and `db:wipe` that
     * artisan_destructive exists to gate. RunArtisan refuses those; running
     * the same thing through a shell should not be the way around it. The
     * narrower guard wins.
     *
     * Only `allowlist` mode is affected. `approve` already puts a human in
     * front of every command, and `yolo` is unrestricted by definition and
     * documented as such.
     */
    private function checkArtisan(string $command): ?string
    {
        if (! preg_match('#^(?:php\s+)?(?:\./)?artisan\s+(.+)$#i', trim($command), $match)) {
            return null;
        }

        $artisan = trim($match[1]);

        $destructive = $this->commandGuard->resolveList(config('tackle.artisan_destructive', []));

        if ($this->commandGuard->matches($artisan, $destructive)) {
            return "Refused: 'php artisan {$artisan}' is in artisan_destructive, which requires terminal "
                .'confirmation. Shell mode is allowlist, so there is nobody to confirm. Use RunArtisan in an '
                .'interactive session, or run it yourself.';
        }

        $allowlist = $this->commandGuard->resolveList(config('tackle.artisan_allowlist', []));

        if ($this->commandGuard->check($artisan, $allowlist) !== null) {
            return "Refused: 'php artisan {$artisan}' is not in the artisan allowlist. Being able to run a shell "
                .'does not widen what artisan may do. Allowed: '.(implode(', ', $allowlist) ?: '(none)');
        }

        return null;
    }

    private function runWithApproval(string $command): string
    {
        if ($refusal = $this->gateDestructive($command)) {
            return $refusal;
        }

        $permissions = app(PermissionStore::class);

        // The user has previously said "always allow" to this exact command.
        if ($permissions->allows($command)) {
            return $this->execute($command);
        }

        $interaction = $this->interaction();

        if (method_exists($interaction, 'confirmWithAlways')) {
            $choice = $interaction->confirmWithAlways(
                label: 'The agent wants to run a shell command. Allow it?',
                hint: $command,
            );

            if ($choice === 'always') {
                // A destructive command is never remembered. "Always allow"
                // for a command that wipes a working tree is a loaded gun left
                // on the table for the next session.
                if (! DestructiveCommand::matches($command, $this->commandGuard)) {
                    $permissions->allow($command);
                }
            }

            if ($choice === 'always' || $choice === 'yes') {
                return $this->execute($command);
            }

            return "User denied execution of: '{$command}'";
        }

        $approved = $interaction->confirm(
            label: 'The agent wants to run a shell command. Allow it?',
            default: false,
            hint: $command,
        );

        if ($approved) {
            return $this->execute($command);
        }

        // With no terminal, shell=approve has no one to approve it. Refusing is
        // the only safe reading — say why, rather than blaming a user who is not there.
        return $interaction->isInteractive()
            ? "User denied execution of: '{$command}'"
            : 'Shell execution requires per-command approval (shell=approve) but no interactive user is '
              ."available, so it was refused: '{$command}'. For unattended runs use shell=allowlist, or pass "
              .'--yes to approve automatically.';
    }

    private function runUnrestricted(string $command): string
    {
        // yolo means no prompts for ordinary commands. It does not mean
        // permission to destroy.
        if ($refusal = $this->gateDestructive($command)) {
            return $refusal;
        }

        return $this->execute($command);
    }

    private function execute(string $command): string
    {
        $result = Process::path($this->pathGuard->workspace())
            ->timeout(60)
            ->run($command);

        if ($result->failed()) {
            return "Command failed (exit {$result->exitCode()}):\n".$result->errorOutput();
        }

        return Utf8::clean($result->output()) ?: '(Command ran successfully with no output.)';
    }

    private function interaction(): InteractionPolicy
    {
        return $this->interaction ??= app(InteractionPolicy::class);
    }
}
