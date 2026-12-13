<?php

namespace Tackle\Commands;

use Illuminate\Console\Command;
use Tackle\Support\EnvWriter;
use Tackle\Support\LocalCapabilities;
use Tackle\Support\LocalDiscovery;
use Tackle\Support\LocalEndpoint;
use Tackle\Support\LocalServer;

/**
 * Points Tackle at an AI server that runs on this machine or the network.
 *
 * The command finds the servers, says what each one serves, and prints the
 * configuration that selects one. Nothing is written unless it is asked for.
 */
class LocalCommand extends Command
{
    protected $signature = 'tackle:local
        {--url= : Base URL of a local OpenAI-compatible server, skipping the search}
        {--model= : The model to use on that server}
        {--write : Write the configuration to the environment file instead of printing it}
        {--check : Report what was found and change nothing}';

    protected $description = 'Find the AI servers running on this machine or the local network, and point Tackle at one.';

    public function handle(LocalDiscovery $discovery, LocalCapabilities $capabilities): int
    {
        $url = $this->option('url');

        if (is_string($url) && $url !== '') {
            $target = $this->targetFromUrl($url, $this->option('model'));

            if ($target === null) {
                return self::FAILURE;
            }
        } else {
            $servers = $discovery->discover();

            if ($servers === []) {
                $this->reportNothingFound($discovery);

                return self::FAILURE;
            }

            $this->renderServers($servers);

            if ($this->option('check')) {
                return self::SUCCESS;
            }

            $target = $this->targetFromServers($servers);

            if ($target === null) {
                return self::FAILURE;
            }
        }

        if ($this->option('check')) {
            return self::SUCCESS;
        }

        $this->reportTools($capabilities, $target['url'], $target['model']);

        $lines = $this->envLines($target);

        if (! $this->option('write')) {
            $this->components->info('Add this to your .env:');

            foreach ($lines as $key => $value) {
                $this->line("  {$key}={$value}");
            }

            $this->line('');
            $this->line('  Then check it: <fg=cyan>php artisan tackle:health --probe-provider</>');

            return self::SUCCESS;
        }

        $path = (string) config('tackle.local.env_path', base_path('.env'));
        (new EnvWriter)->set($path, $lines);

        $this->components->info('Written to '.$path);
        $this->line('  Then check it: <fg=cyan>php artisan tackle:health --probe-provider</>');

        return self::SUCCESS;
    }

    /**
     * The servers and what they serve.
     *
     * @param  array<int, LocalServer>  $servers
     */
    private function renderServers(array $servers): void
    {
        $rows = [];

        foreach ($servers as $server) {
            $models = $server->modelIds();

            $rows[] = [
                $server->label(),
                $models === [] ? '<fg=yellow>none loaded</>' : implode(', ', $models),
                $server->latencyMs() > 0 ? $server->latencyMs().' ms' : '-',
            ];
        }

        $this->table(['Server', 'Models', 'Latency'], $rows);
    }

    /**
     * The server and model the session should use.
     *
     * @param  array<int, LocalServer>  $servers
     * @return array{url: string, model: ?string, context: ?int}|null
     */
    private function targetFromServers(array $servers): ?array
    {
        $server = $servers[0];

        if (count($servers) > 1 && $this->input->isInteractive()) {
            $labels = array_map(fn (LocalServer $candidate) => $candidate->label(), $servers);
            $server = $servers[$this->choice('Which server should Tackle use?', $labels, 0)];
        }

        $model = $this->option('model');

        if (! is_string($model) || $model === '') {
            $models = $server->modelIds();

            if ($models === []) {
                $this->components->error('That server has no model loaded. Load one and run this command again.');

                return null;
            }

            $model = count($models) > 1 && $this->input->isInteractive()
                ? $this->choice('Which model?', $models, 0)
                : $models[0];
        }

        return [
            'url' => $server->label(),
            'model' => $model,
            'context' => $server->contextTokens($model),
        ];
    }

    /**
     * The server and model when the caller named them.
     *
     * @return array{url: string, model: ?string, context: ?int}|null
     */
    private function targetFromUrl(string $url, mixed $model): ?array
    {
        $endpoint = LocalEndpoint::fromUrl($url);

        if ($endpoint === null) {
            $this->components->error("'{$url}' is not a URL this command can use.");

            return null;
        }

        return [
            'url' => $endpoint->base(),
            'model' => is_string($model) && $model !== '' ? $model : null,
            'context' => null,
        ];
    }

    /**
     * Whether the chosen model can call tools.
     */
    private function reportTools(LocalCapabilities $capabilities, string $url, ?string $model): void
    {
        if ($model === null) {
            return;
        }

        $endpoint = LocalEndpoint::fromUrl($url);

        if ($endpoint === null) {
            return;
        }

        $supported = $capabilities->supportsTools($endpoint, $model);

        match ($supported) {
            true => $this->components->twoColumnDetail('Tools', '<fg=green>supported</>'),
            false => $this->components->twoColumnDetail('Tools', '<fg=yellow>not supported — this model cannot drive the agent</>'),
            default => $this->components->twoColumnDetail('Tools', '<fg=yellow>unknown — the server did not answer the probe</>'),
        };
    }

    /**
     * The environment lines that select this server.
     *
     * @param  array{url: string, model: ?string, context: ?int}  $target
     * @return array<string, string>
     */
    private function envLines(array $target): array
    {
        $lines = [
            'AI_CODE_PROVIDER' => 'openai-compatible',
            'OPENAI_COMPATIBLE_URL' => $target['url'],
        ];

        if ($target['model'] !== null) {
            $lines['AI_CODE_MODEL'] = $target['model'];
        }

        // The window the server reported, so the session does not hold more
        // than the model can take.
        if ($target['context'] !== null) {
            $lines['AI_CODE_LOCAL_CONTEXT'] = (string) ($target['context'] * 4);
        }

        return $lines;
    }

    /**
     * What to do when nothing answered.
     */
    private function reportNothingFound(LocalDiscovery $discovery): void
    {
        $this->components->error('No local AI server answered.');

        $tried = array_map(fn (LocalEndpoint $endpoint) => $endpoint->base(), $discovery->candidates());

        if ($tried !== []) {
            $this->line('  Tried: '.implode(', ', $tried));
        }

        $this->line('  Start a server (vLLM, LocalAI, llama.cpp, LM Studio, Ollama…), or declare it in');
        $this->line('  <fg=cyan>tackle.local.hosts</> and try again.');
    }
}
