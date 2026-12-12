<?php

namespace Tackle\Commands;

use Composer\InstalledVersions;
use Illuminate\Console\Command;
use Laravel\Ai\Contracts\Tool;
use Tackle\Contracts\InteractionPolicy;
use Tackle\Mcp\McpServer;
use Tackle\Support\DenyInteraction;
use Tackle\Support\EventedTool;
use Tackle\Support\ShieldedTool;
use Tackle\Tools\AskUser;
use Tackle\Tools\ConfirmAction;

class McpCommand extends Command
{
    protected $signature = 'tackle:mcp';

    protected $description = 'Serve Tackle tools over the Model Context Protocol (stdio) for clients like Claude Code, Cursor, and Zed.';

    /**
     * Tools that require an interactive terminal and can never be served
     * over MCP — a client has no TTY to answer their prompts.
     */
    private const INTERACTIVE_TOOLS = [
        AskUser::class,
        ConfirmAction::class,
    ];

    public function handle(): int
    {
        // An MCP client has no terminal. Any tool that prompts would wedge the
        // stdio session waiting on input that can never arrive — including tools
        // users scaffold themselves with tackle:tool.
        $this->laravel->instance(InteractionPolicy::class, new DenyInteraction);

        $tools = $this->resolveTools();

        if ($tools === []) {
            fwrite(STDERR, "tackle:mcp: no tools configured — check config('tackle.mcp.tools').\n");

            return self::FAILURE;
        }

        $server = new McpServer($tools, 'laravel-tackle', $this->packageVersion());

        // STDOUT belongs to the protocol; anything else corrupts the stream.
        $server->run(STDIN, STDOUT);

        return self::SUCCESS;
    }

    /**
     * @return list<Tool>
     */
    private function resolveTools(): array
    {
        $tools = [];

        foreach (config('tackle.mcp.tools', []) as $class) {
            if (in_array($class, self::INTERACTIVE_TOOLS, true)) {
                fwrite(STDERR, "tackle:mcp: skipping {$class} — interactive tools cannot be served over MCP.\n");

                continue;
            }

            if (! class_exists($class) || ! is_subclass_of($class, Tool::class)) {
                fwrite(STDERR, "tackle:mcp: skipping {$class} — not a Tackle tool class.\n");

                continue;
            }

            $tools[] = $this->laravel->make($class);
        }

        // The MCP path gets the same safety layer as an interactive session:
        // pre_tool hooks, the ToolCalling veto, the result cap, and secret
        // redaction. Without this, a policy hook an application defines is
        // silently not applied to every tool an external client can call.
        return EventedTool::wrap(ShieldedTool::wrap($tools));
    }

    /**
     * The version this package reports over MCP.
     *
     * The fork ships under its own name. The original is checked as well, so
     * an installation that has not switched yet still reports a real version
     * instead of "dev".
     */
    private function packageVersion(): string
    {
        foreach (['freddymx/laravel-tackle', 'jordandalton/laravel-tackle'] as $package) {
            if (class_exists(InstalledVersions::class) && InstalledVersions::isInstalled($package)) {
                return InstalledVersions::getPrettyVersion($package) ?? 'dev';
            }
        }

        return 'dev';
    }
}
