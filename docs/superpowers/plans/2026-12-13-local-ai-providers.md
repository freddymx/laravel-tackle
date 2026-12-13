# Local AI providers — implementation plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Make Laravel Tackle detect, configure for, and adapt to OpenAI-compatible AI providers running on the user's own machine or LAN.

**Architecture:** Seven new units under `Tackle\Support` plus one command. `LocalEndpoint` parses and classifies URLs; `LocalDiscovery` probes candidates in parallel; `LocalModels` and `LocalCapabilities` read what a server can do; `LocalMode` decides whether the active provider is local and what that implies; `LocalCommand` discovers, reports and configures. The mode's effects are applied as config overrides in `TackleServiceProvider::packageRegistered()`, before any agent, budget tracker or provider is resolved.

**Tech Stack:** PHP 8.4+, Laravel 12/13, `laravel/ai` 1.6, Pest 5, Laravel HTTP client (`Http::pool`), spatie/laravel-package-tools.

## Global Constraints

- PHP ^8.4, Laravel ^12.62 || ^13.15, laravel/ai ^1.6.
- Namespace `Tackle`; public API, existing commands and config keys must not change.
- One new command (`tackle:local`) and one new config section (`tackle.local`).
- Prompt caching is already a no-op outside Anthropic — do not touch it.
- The package never mutates an application's `.env` unless `--write` is passed.
- Commit style: imperative subject plus a body that explains the why. No trailers.
- `composer.lock` stays out of git. Verify with `./vendor/bin/pest`, `./vendor/bin/pint --test` and `composer validate`.

---

### Task 1: LocalEndpoint — URL parsing and local classification

**Files:**
- Create: `src/Support/LocalEndpoint.php`
- Test: `tests/Unit/LocalEndpointTest.php`

**Interfaces:**
- Produces: `Tackle\Support\LocalEndpoint::fromUrl(string $url): ?self`, `->base(): string` (normalised, with `/v1`), `->host(): string`, `->port(): ?int`, `->isLoopback(): bool`, `->isPrivate(): bool`, `->isLocal(): bool`, `->url(): string` (as given).

- [ ] Write `tests/Unit/LocalEndpointTest.php` covering: loopback (`127.0.0.1`, `127.0.0.5`, `::1`, `localhost`, `foo.localhost`); private (`10.1.2.3`, `172.16.0.1`, `172.31.255.255`, `192.168.1.10`, `100.103.128.28`, `169.254.1.1`, `fd00::1`, `fe80::1`); bare LAN hostname (`omarchy`); public (`api.openai.com`, `8.8.8.8`, `example.com`) never local; base normalisation (`http://host:13305` -> `http://host:13305/v1`, trailing slash removed, an existing `/v1` kept, a deeper path kept); invalid URL returns null; port parsing; default port by scheme.
- [ ] Run `./vendor/bin/pest tests/Unit/LocalEndpointTest.php` — expect failure (class missing).
- [ ] Implement `LocalEndpoint` as an immutable value object: parse with `parse_url`, keep the original url, compute `base()` by trimming the trailing slash and appending `/v1` only when the path is empty or `/`; `isLoopback()` covers `127.0.0.0/8`, `::1`, `localhost`, `*.localhost`; `isPrivate()` covers RFC1918, `100.64/10`, `169.254/16`, `fc00::/7`, `fe80::/10` and hostnames without a dot; `isLocal()` is either.
- [ ] Run the test file — expect pass.
- [ ] Commit: `"Classify local AI endpoints by URL"`.

### Task 2: LocalServer and LocalModels

**Files:**
- Create: `src/Support/LocalServer.php`, `src/Support/LocalModels.php`
- Test: `tests/Unit/LocalModelsTest.php`

**Interfaces:**
- Produces: `LocalServer::__construct(LocalEndpoint $endpoint, array $models, int $latencyMs)` with `->endpoint()`, `->models()`, `->latencyMs()`, `->label()`; `LocalModels::fromResponse(array $payload): array` returning `[['id' => string, 'context' => ?int], ...]`; `LocalModels::contextChars(array $models, string $id): ?int`.

- [ ] Write tests: payload `{"data":[{"id":"qwen3-8b"},{"id":"llama-3.3-70b"}]}` yields two models; context read from `context_length`, `max_model_len`, `n_ctx`, `max_context_length` (first match wins); a model without a context key yields null; a payload without `data` yields an empty list.
- [ ] Run the test — expect failure.
- [ ] Implement both classes. `LocalModels` reads the context keys in a fixed order and keeps the first non-null value.
- [ ] Run the test — expect pass.
- [ ] Commit: `"Read models and context windows from a local server"`.

### Task 3: LocalDiscovery and LocalCapabilities

**Files:**
- Create: `src/Support/LocalDiscovery.php`, `src/Support/LocalCapabilities.php`
- Test: `tests/Unit/LocalDiscoveryTest.php`, `tests/Unit/LocalCapabilitiesTest.php`

**Interfaces:**
- Consumes: `LocalEndpoint`, `LocalModels`.
- Produces: `LocalDiscovery::discover(): array` returning `LocalServer[]`; `LocalDiscovery::candidates(): array` returning `LocalEndpoint[]`; `LocalCapabilities::supportsTools(LocalEndpoint $endpoint, string $model): ?bool` (null when undetermined).

- [ ] Write discovery tests with `Http::fake`: a server answering `{"data":[{"id":"m"}]}` on `/v1/models` is found; a server answering `{"error":…}` is not; a connection error is not a server; the configured `tackle.local.hosts` are probed; the well-known loopback ports are probed; duplicates are collapsed; `tackle.local.endpoints` are probed.
- [ ] Write capability tests: a response whose message carries a `tool_calls` array yields true; a plain text reply yields false; a transport error yields null.
- [ ] Run both test files — expect failure.
- [ ] Implement `LocalDiscovery`: build candidates from `config('tackle.local.endpoints')`, `config('tackle.local.hosts')`, the well-known ports on loopback, and the provider URL currently configured; probe `GET {base}/models` with `Http::pool`, a `tackle.local.probe_timeout` seconds timeout, and accept only payloads carrying `data[].id`; record latency.
- [ ] Implement `LocalCapabilities`: one `POST {base}/chat/completions` with a trivial tool schema and `tools` enabled; true when the reply contains `tool_calls`, false when it does not, null on transport error.
- [ ] Run both test files — expect pass.
- [ ] Commit: `"Discover local servers and their capabilities"`.

### Task 4: LocalMode — the automatic mode and its effects

**Files:**
- Create: `src/Support/LocalMode.php`
- Modify: `config/tackle.php` (new `local` section), `src/TackleServiceProvider.php` (`packageRegistered()`)
- Test: `tests/Unit/LocalModeTest.php`, `tests/Feature/LocalModeEffectsTest.php`

**Interfaces:**
- Consumes: `LocalEndpoint`, `LocalModels`.
- Produces: `LocalMode::active(): bool`, `LocalMode::contextChars(): ?int`, `LocalMode::timeout(): int`, `LocalMode::providerUrl(): ?string`, `LocalMode::apply(): void`.

- [ ] Write `LocalModeTest`: active when the configured provider URL is loopback or private; inactive for a public URL; `contextChars()` prefers the model window reported by the server, then `tackle.local.context_chars`, then null; `timeout()` returns `tackle.local.timeout` (300) in local mode.
- [ ] Write `LocalModeEffectsTest`: in local mode the effective pricing is 0/0, `tackle.max_context_chars` is capped at the model window, the compaction threshold is derived from that ceiling, and `ProviderCredentials::missing()` returns null; none of that happens in cloud mode.
- [ ] Run both — expect failure.
- [ ] Implement `LocalMode::apply()`: force `tackle.pricing.input_per_mtok` and `output_per_mtok` to 0.0 when local and no explicit pricing is configured; cap `tackle.max_context_chars` at the model window; derive `tackle.compaction.threshold_chars` at 40% of the ceiling; leave the prompt-cache setting alone.
- [ ] Wire `packageRegistered()`: call `LocalMode::apply()` before the budget tracker is resolved, and set `config('ai.providers.openai-compatible.models.text.default')` to `config('tackle.model')` when that provider is active and has no default text model.
- [ ] Run both — expect pass.
- [ ] Commit: `"Adapt Tackle when the provider runs locally"`.

### Task 5: tackle:local — the command

**Files:**
- Create: `src/Commands/LocalCommand.php`, `src/Support/EnvWriter.php`
- Modify: `src/TackleServiceProvider.php` (register the command)
- Test: `tests/Feature/LocalCommandTest.php`

**Interfaces:**
- Consumes: `LocalDiscovery`, `LocalCapabilities`, `LocalServer`.
- Produces: `php artisan tackle:local {--url=} {--model=} {--write} {--check}`.

- [ ] Write tests: the command lists discovered servers and their models; `--url` and `--model` skip discovery and print the `.env` lines; `--write` applies the lines to the application's `.env` idempotently and leaves unrelated lines untouched; a second run does not duplicate lines.
- [ ] Run the test — expect failure.
- [ ] Implement `EnvWriter::set(string $path, array $values): array` — replaces an existing key in place, appends a missing key, keeps every other line and the file's trailing newline.
- [ ] Implement `LocalCommand`: discover; print a table of servers, models, tool support and context; with `--url`/`--model` build the lines (`AI_CODE_PROVIDER=openai-compatible`, `OPENAI_COMPATIBLE_URL=`, `AI_CODE_MODEL=`); without `--write` print them, with `--write` apply them to `base_path('.env')` and say so.
- [ ] Run the test — expect pass.
- [ ] Commit: `"Add the tackle:local command"`.

### Task 6: Health section for local providers

**Files:**
- Modify: `src/Commands/HealthCommand.php`
- Test: `tests/Feature/HealthCommandLocalTest.php`

- [ ] Write tests: the health output names the provider URL, says whether it is local, lists the reachable local servers, and reports an unreachable configured local endpoint as a failure with a remedy.
- [ ] Run — expect failure.
- [ ] Implement the section, reusing `LocalDiscovery` and `LocalMode`.
- [ ] Run — expect pass.
- [ ] Commit: `"Explain local provider state in tackle:health"`.

### Task 7: Documentation and pinned surface

**Files:**
- Modify: `README.md`, `CHANGELOG.md`, `UPGRADE.md`, `resources/boost/guidelines/core.blade.php`, `tests/Unit/PackageCompatibilityTest.php`

- [ ] Add a README section on local providers: the command, the `.env` keys, what local mode changes, the supported servers.
- [ ] Add the CHANGELOG entry and an UPGRADE note that local providers are now detected and adapted to.
- [ ] Add the `tackle.local` keys to the Boost guidelines table.
- [ ] Extend `PackageCompatibilityTest` to pin the new command name and the `tackle.local` config root.
- [ ] Commit: `"Document local provider support"`.

### Task 8: Verification and release

- [ ] `./vendor/bin/pest` — every test green.
- [ ] `./vendor/bin/pint --test` — no style violations.
- [ ] `composer validate --no-check-publish` — valid.
- [ ] Verify on PHP 8.4 as well: `"/Users/alfredo.pineda/Library/Application Support/Herd/bin/php84" vendor/bin/pest`.
- [ ] Commit any fixes, push `main`, confirm the CI matrix is green.
