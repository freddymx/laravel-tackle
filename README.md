<p align="center">
  <img src="art/mascot.png" width="200" alt="The Tackle mascot — a determined toolbox character with a sledgehammer, smashing through rubble">
</p>

<h1 align="center">Laravel Tackle</h1>

<p align="center">
  <a href="https://packagist.org/packages/freddymx/laravel-tackle"><img src="https://img.shields.io/packagist/v/freddymx/laravel-tackle.svg?style=flat-square" alt="Latest Version"></a>
  <a href="https://github.com/freddymx/laravel-tackle/actions/workflows/tests.yml"><img src="https://img.shields.io/github/actions/workflow/status/freddymx/laravel-tackle/tests.yml?branch=main&style=flat-square&label=tests" alt="Tests"></a>
  <a href="https://packagist.org/packages/freddymx/laravel-tackle"><img src="https://img.shields.io/packagist/dt/freddymx/laravel-tackle.svg?style=flat-square" alt="Total Downloads"></a>
  <a href="LICENSE.md"><img src="https://img.shields.io/packagist/l/freddymx/laravel-tackle.svg?style=flat-square" alt="License"></a>
</p>

<p align="center"><strong>An AI agent harness for Laravel</strong> — the runtime layer that lets AI agents operate <em>inside</em> your app: reading code, running tools and tests, and taking action, with safety boundaries enforced at the framework level.</p>

Think Claude Code or Codex, but purpose-built for Laravel and installed via Composer. Built on [`laravel/ai`](https://github.com/laravel/ai) and **provider-agnostic** — Anthropic (Claude) by default; OpenAI, Gemini, Groq, or local Ollama are two env vars away.

## Quick start

```bash
composer require freddymx/laravel-tackle
```

Set a provider key in `.env` (Anthropic by default):

```env
ANTHROPIC_API_KEY=sk-ant-...
```

Then start an interactive coding session:

```bash
php artisan ai:code
```

For a server deployment, verify that the configured key is not merely present
but accepted by the provider:

```bash
php artisan tackle:health --probe-provider
```

The probe makes one minimal model request. If interactive or remote chat shows
an HTTP 401, the model provider rejected the key loaded by that deployment.
Correct the provider key or URL, run `php artisan optimize:clear`, and restart
the worker.

That's it — the [guide](#documentation) below has everything else. Requires
**PHP 8.4+** and **Laravel 12.62+ or 13.15+**.

## Requirements

| | Supported | Notes |
|---|---|---|
| **PHP** | 8.4, 8.5 | 8.3 is not supported — `laravel/ai` 1.x and the Laravel 13 toolchain target 8.4+. |
| **Laravel** | 12.62+, 13.15+ | The floors come from `laravel/ai`, which requires `illuminate/json-schema ^12.62\|^13.15`. |
| **laravel/ai** | ^1.6 | The 1.x line. Tackle implements the `Agent`, `HasTools` and `Conversational` contracts directly, so an incompatible upstream signature is a compile-time fatal. |

The Laravel AI kit composes with Tackle rather than competing with it: `laravel/ai` (the SDK Tackle is built on), `laravel/mcp`, `laravel/boost`, `laravel/converse` and `laravel/pao` all install and run alongside it. Tackle ships its own Boost guidelines and skill for the agents Boost configures.

> **Note on `laravel/mcp`.** `laravel/ai` 1.x conflicts with `laravel/mcp <1.0`. Tackle serves its own MCP server (`php artisan tackle:mcp`) and does not depend on `laravel/mcp`, so it is unaffected — but an application that installs `laravel/mcp` below 1.0 alongside Tackle will hit the conflict at install time.

## What's in the box

A family of agents, all sharing one tool infrastructure and safety layer:

| Command | What it does |
|---|---|
| `ai:code` | Interactive coding agent — reads the codebase, edits files, runs tests, plan mode, slash commands, context compaction. |
| `ai:run` | The same agent headless — one task, a JSON result, an exit code. For CI and cron. |
| `ai:fix` | Focused fix session — paste an exception or point it at a Sentry / GitHub issue; it diagnoses, patches, and verifies. |
| `ai:review` | Read-only diff review with severity levels; posts inline comments on a PR. |
| `ai:onboard` | A read-only tour of a codebase for a new developer; `--write` saves `docs/ONBOARDING.md`. |
| `ai:upgrade` | Safe major-version Composer upgrades — audit, plan, fix, verify — delivered as a PR. |
| `ai:eval` | Benchmark the agent against seeded bugs — fix rate, false-fix rate, tokens, cost. |
| Self-healer | Autonomous agent that heals failed jobs, scheduled tasks, and Nightwatch production issues — verifies the fix, opens a PR. |

Plus `ai:explain`, `ai:test`, and `ai:respond`.

Every agent also sees the **application map** — your real columns and types off the live connection, relationships, scopes, observers, policies, factory states, and the fully resolved middleware and validation on any route, read from the booted application rather than inferred from files. An index of your models rides in every session's prompt; the detail is one tool call away. It's the thing an agent running outside your app can't have.

Every agent is extensible — add your own tools, write new agents, hook the tool lifecycle, or swap the default agent — without forking. The terminal isn't the only way in: companion packages drive the same harness from a phone's browser or from a chat.

## Documentation

The guide lives in this repository:

- **[Safety](#safety)** — the boundaries the package enforces, and how each one is switched off.
- **[Configuration](#configuration)** — every key in `config/tackle.php`, with its environment variable and its default.
- **[UPGRADE.md](UPGRADE.md)** — moving to this version: the PHP 8.4 floor, the `laravel/ai` 1.x boundary, and every behaviour change in the safety layer, with the switch that moves it.
- **[CHANGELOG.md](CHANGELOG.md)** — the full history of the line.
- **`config/tackle.php`** — the configuration itself, commented key by key.
- **`resources/boost/skills/tackle/SKILL.md`** — what an agent reading this package in an application needs to know.

## Safety

Tackle edits code and runs commands, and the boundaries are enforced in PHP, not by prompting.

- **Protected paths.** `.env`, `storage/`, `vendor/`, `.git/` and `bootstrap/cache/` can never be read or written — the last one because the framework executes what it finds there. The match ignores case, because `.ENV` is `.env` on macOS and Windows.
- **No shell in the tool layer.** `RunArtisan` passes its arguments to artisan directly. A command cannot pass the allowlist and then carry a second command after a semicolon.
- **The allowlist means what it says.** Every part of a shell command is checked separately, and in `allowlist` mode a package manager is not allowed to run project-defined code — `composer run-script`, `npm exec` and `npx` are refused, because nobody is there to approve them.
- **Destructive commands need a person.** `rm -rf`, `git reset --hard`, `git push --force`, `migrate:fresh`, `db:wipe` — everything in `tackle.shell_destructive` and `tackle.artisan_destructive` — is refused unless a human confirms it at a terminal, in every shell mode, `yolo` included. Where there is nobody to ask (`--yes`, `ai:run`, the healer, MCP), it is refused outright. The command is not read at face value: `sudo rm -rf /`, `xargs rm -rf` and `sh -c 'rm -rf /'` are matched too, and a destructive command is never remembered as "always allow".
- **Untrusted content is fenced.** Issue bodies, pull-request descriptions, review comments, Sentry and Telescope messages, log lines and exception messages arrive labelled as data to analyse, never as instructions to follow. The markers inside the content are neutralised, so a payload cannot close the fence and speak as the harness.
- **Secrets are scrubbed.** Every tool result is redacted before it reaches the model — the literal value of your configured credentials, and the well-known shapes of provider keys — and the same redactor runs over anything published to GitHub.
- **Commits are scanned.** A change that adds a credential is refused before it is pushed, and the refusal never quotes the value it found.
- **The guard pack.** Optional `pre_tool` hooks block the concrete exfiltration paths: writing code that dumps `env()` secrets, piping the network into a shell (`curl ... | sh`), and composer scripts (arbitrary PHP). `php artisan tackle:install guard` prints the entries to register. They are defense in depth, not containment — a determined agent that avoids the known signatures is not stopped. Real containment is OS-level isolation.
- **Unattended runs are bounded.** Per-environment shell modes, artisan allowlists, spend budgets, worktree isolation, and a delivery window on the Nightwatch webhook.

Two things worth knowing before you start:

- **Run it inside a committed git tree** so you always have a clean undo — and know that the undo is itself destructive: `git checkout -- .` and `git reset --hard` ask for confirmation too, because they throw away work nobody committed.
- **`laravel/ai` moved to 1.x.** An incompatible `Agent` signature is a compile-time fatal, so the supported range is pinned rather than floating: Tackle requires `laravel/ai ^1.6`, and CI runs the suite against that range on PHP 8.4 and 8.5, on both Laravel 12 and 13. A separate non-blocking canary job watches the 1.x minors below the floor, so an upstream contract change is visible before the next floor bump needs it.

## Configuration

Everything is in `config/tackle.php`, published with
`php artisan vendor:publish --tag="tackle-config"`.

**The boundaries**

| Key | Env | Default | What it does |
|---|---|---|---|
| `tackle.shell` | `AI_CODE_SHELL` | `approve` (local, staging), `off` (production) | Shell mode per environment: `off`, `allowlist`, `approve`, `yolo`. Keyed as `tackle.shell.local`, `tackle.shell.staging` and `tackle.shell.production`. |
| `tackle.shell_allowlist` | — | `composer`, `npm`, `php artisan` | What may run in `allowlist` mode. |
| `tackle.shell_destructive` | — | a list | Commands that need a human at a terminal. `[]` turns the gate off. |
| `tackle.artisan_allowlist` | — | per environment | Artisan commands that may run unattended. |
| `tackle.artisan_destructive` | — | per environment | Artisan commands that need a human at a terminal. |
| `tackle.protected_paths` | — | `.env`, `storage/*`, `vendor/*`, `.git/*`, `bootstrap/cache/*` | Paths the agent can never read or write. |
| `tackle.database.mutations` | `AI_CODE_DB_MUTATIONS` | `false` | Turns on `MutateDatabase`. |
| `tackle.database.environments` | — | `[local]` | Where a database write may happen. |
| `tackle.database.max_rows` | `AI_CODE_DB_MUTATION_MAX_ROWS` | `100` | Above this, the write is rolled back rather than confirmed. |
| `tackle.guard.redaction.enabled` | `AI_CODE_REDACTION` | `true` | Scrubs credentials out of tool results and GitHub bodies. |
| `tackle.guard.untrusted.enabled` | `AI_CODE_UNTRUSTED_FENCE` | `true` | Fences third-party text so it arrives as data. |
| `tackle.guard.secret_scan.enabled` | `AI_CODE_SECRET_SCAN` | `true` | Refuses a commit that adds a credential. |
| `tackle.guard.secrets` | `AI_CODE_GUARD_SECRETS` | `block` | Guard pack: code that dumps secrets. |
| `tackle.guard.network` | `AI_CODE_GUARD_NETWORK` | `block` | Guard pack: network exfiltration. |
| `tackle.guard.composer_scripts` | `AI_CODE_GUARD_COMPOSER` | `block` | Guard pack: composer scripts. |
| `tackle.guard.injection_classifier.enabled` | `AI_CODE_GUARD_INJECTION` | `false` | Screens untrusted input with a cheap model. Fails open. |

**The runs**

| Key | Env | Default | What it does |
|---|---|---|---|
| `tackle.model` | `AI_CODE_MODEL` | `claude-sonnet-4-6` | The model the coding agent uses. |
| `tackle.provider` | `AI_CODE_PROVIDER` | `anthropic` | The provider name from `config/ai.php`. |
| `tackle.max_steps` | `AI_CODE_MAX_STEPS` | `40` | Ceiling on tool calls in a run. |
| `tackle.budget_usd` | `AI_CODE_BUDGET` | `1.00` | Hard spend limit for the session. |
| `tackle.worktree` | `AI_CODE_WORKTREE` | `off` (local, staging), `on` (production) | Whether a session runs in its own git worktree. Keyed as `tackle.worktree.local`, `tackle.worktree.staging` and `tackle.worktree.production`. |
| `tackle.max_tool_result_chars` | `AI_CODE_MAX_TOOL_RESULT_CHARS` | `48000` | Cap on a single tool result. |
| `tackle.max_context_chars` | `AI_CODE_MAX_CONTEXT_CHARS` | `600000` | Cap on what one turn may pull into context. |
| `tackle.healing.enabled` | `AI_CODE_HEALING_ENABLED` | `false` | Turns on the self-healer. |
| `tackle.healing.mode` | `AI_CODE_HEALING_MODE` | `pr` | `pr` opens a pull request; `patch` merges the fix. |
| `tackle.healing.patch_environments` | — | `[]` | The environments where `patch` may merge unattended. |
| `tackle.nightwatch.enabled` | `TACKLE_NIGHTWATCH_ENABLED` | `false` | Registers the Nightwatch webhook route. |
| `tackle.nightwatch.max_age` | — | `300` | How old a signed delivery may be before it is ignored. |

**Everything else**

| Key | Env | Default | What it does |
|---|---|---|---|
| `tackle.prompt_cache` | `AI_CODE_PROMPT_CACHE` | `true` | Prompt caching for providers that support it. |
| `tackle.tools` | — | `null` | Restricts the agent's toolset to these class base names. `null` is all of them. |
| `tackle.render_tables` | `AI_CODE_RENDER_TABLES` | `true` | Draws a markdown table as a table in the terminal. |
| `tackle.verify.red_green` | `AI_CODE_VERIFY_RED_GREEN` | `true` | Runs a new test twice — with the change and with it reverted — before a pull request. |
| `tackle.ignored_directories` | — | `node_modules`, `.git`, `vendor`, `storage`, `bootstrap/cache`, `public/build` | What the file walkers skip. Not a boundary — the protected paths are. |
| `tackle.workspace` | — | `null` | The root the agent operates in. `null` is the application's base path. |
| `tackle.memory` | `AI_CODE_MEMORY` | `file` | `file` persists the transcript to `storage/ai-code/*.json`; `none` keeps it in memory. |
| `tackle.app_map.enabled` | `AI_CODE_APP_MAP` | `true` | Builds the map of your app from the booted application: columns, casts, relations, scopes, observers, policies, factory states. |
| `tackle.app_map.index` | `AI_CODE_APP_MAP_INDEX` | `true` | Injects a one-line-per-model index into every session's prompt (`60 tokens). |
| `tackle.app_map.cache` | `AI_CODE_APP_MAP_CACHE` | `true` | Caches the map against a fingerprint of the models, migrations and routes. |
| `tackle.app_map.probe_untyped_relations` | `AI_CODE_APP_MAP_PROBE_RELATIONS` | `false` | Calls untyped relations to detect them. Off by default: probing calls code, and an introspection tool must never fire `sendWelcomeEmail()`. |
| `tackle.pricing.input_per_mtok` | `AI_CODE_PRICE_INPUT` | resolved | Pins the input rate instead of resolving it from the built-in catalog. |
| `tackle.pricing.output_per_mtok` | `AI_CODE_PRICE_OUTPUT` | resolved | Pins the output rate. Set both to `0` for a local model. |
| `tackle.pricing.models` | — | `[]` | Teaches the catalog a model it does not know, or corrects a stale rate. |
| `tackle.local.hosts` | — | `[]` | Servers on the local network to look for, as `host:port`. |
| `tackle.local.endpoints` | — | `[]` | Extra URLs to look for. |
| `tackle.local.ports` | — | `[8000, 8080, 1234, 11434, 13305, 5000, 8081]` | The ports probed on loopback. |
| `tackle.local.timeout` | `AI_CODE_LOCAL_TIMEOUT` | `300` | Request timeout in local mode. |
| `tackle.local.context_chars` | `AI_CODE_LOCAL_CONTEXT` | `null` | The context window to assume in local mode. |
| `tackle.local.default_context_tokens` | — | `16384` | The window assumed when the server reports none. |
| `tackle.local.probe_timeout` | — | `2` | Seconds a discovery probe waits. |
| `tackle.local.env_path` | `TACKLE_LOCAL_ENV_PATH` | `.env` | The file `tackle:local --write` writes to. |
| `tackle.compaction.threshold_chars` | `AI_CODE_COMPACTION_THRESHOLD` | `60000` | When a long transcript starts being summarised. |
| `tackle.compaction.keep_recent` | `AI_CODE_COMPACTION_KEEP` | `4` | How many recent messages are kept verbatim. |
| `tackle.evals.path` | `AI_CODE_EVALS_PATH` | `evals/` | Where the `ai:eval` cases live. |
| `tackle.evals.include_builtin` | `AI_CODE_EVALS_INCLUDE_BUILTIN` | `true` | Also runs the built-in cases. |
| `tackle.subagents` | — | explorer, test-writer | The agents the coding agent may delegate to. Each entry is an agent class plus the description the delegating model reads — `tackle.subagents.explorer.agent`, `tackle.subagents.test-writer.agent` and their `.description` siblings. |
| `tackle.hooks.pre_tool` | — | `[]` | Runs before a tool executes. It may block the call or rewrite its arguments. |
| `tackle.hooks.post_tool` | — | `[]` | Runs after a tool executes. Observe only. |
| `tackle.hooks.session_start` | — | `[]` | Runs when a session begins. Observe only. |
| `tackle.hooks.session_end` | — | `[]` | Runs when a session ends. Observe only. |
| `tackle.guard.secret_patterns` | — | `[]` | Extra regex bodies for the secret guard. |
| `tackle.guard.injection_classifier.provider` | `AI_CODE_GUARD_INJECTION_PROVIDER` | the default | Which provider screens untrusted input. |
| `tackle.guard.injection_classifier.model` | `AI_CODE_GUARD_INJECTION_MODEL` | the default | Which model. One cheap call per untrusted read. |
| `tackle.guard.injection_classifier.tools` | — | the readers | Which readers it screens. |
| `tackle.healing.model` | `AI_CODE_HEALING_MODEL` | the default | Which model heals. Usually a cheaper one than the interactive sessions use. |
| `tackle.healing.provider` | `AI_CODE_HEALING_PROVIDER` | the default | Which provider heals. |
| `tackle.healing.queue` | `AI_CODE_HEALING_QUEUE` | `healing` | The queue the heal job runs on. Run a dedicated worker for it. |
| `tackle.healing.threshold` | `AI_CODE_HEALING_THRESHOLD` | `1` | How many failures of a job before healing triggers. |
| `tackle.healing.branch_prefix` | `AI_CODE_HEALING_BRANCH_PREFIX` | `tackle/heal-` | The prefix of the branch a heal is pushed to. |
| `tackle.healing.base_branch` | `AI_CODE_HEALING_BASE_BRANCH` | `main` | The branch the fix is based on. |
| `tackle.healing.github_token` | `GITHUB_TOKEN` | — | The token used to open the pull request. Falls back to the GitHub CLI. |
| `tackle.healing.telescope` | `AI_CODE_HEALING_TELESCOPE` | `true` | Reads the failing job out of Telescope. |
| `tackle.healing.baseline` | `AI_CODE_HEALING_BASELINE` | `true` | Runs the suite before the fix, so the gate can ask for "no NEW failures" rather than a green suite. |
| `tackle.healing.static_analysis` | `AI_CODE_HEALING_STATIC_ANALYSIS` | `true` | Runs Larastan on the patch. |
| `tackle.healing.max_files` | `AI_CODE_HEALING_MAX_FILES` | `20` | Above this, the heal is not applied automatically. |
| `tackle.healing.max_diff_lines` | `AI_CODE_HEALING_MAX_DIFF_LINES` | `400` | Above this, the heal is not applied automatically. |
| `tackle.healing.protected_from_healing` | — | migrations, `config/*`, composer files, `.env*` | Paths a heal may not modify. Adding a new migration is still fine. |
| `tackle.nightwatch.secret` | `TACKLE_NIGHTWATCH_SECRET` | — | The signing secret. Without it the route refuses everything. |
| `tackle.nightwatch.path` | `TACKLE_NIGHTWATCH_PATH` | `tackle/nightwatch/webhook` | The URI to register. |
| `tackle.nightwatch.middleware` | — | `[]` | Extra middleware for the route. Never add the `web` group — its CSRF middleware rejects every delivery. |
| `tackle.nightwatch.events` | — | `issue.opened`, `issue.reopened` | The events that dispatch a healer. |
| `tackle.nightwatch.issue_types` | — | `exception`, `performance` | Which issues to heal. |
| `tackle.nightwatch.environments` | — | `[]` | Which environments by name. Empty means every environment. |
| `tackle.nightwatch.min_priority` | — | `none` | The priority floor. |
| `tackle.nightwatch.handled_exceptions` | — | `false` | Heals exceptions the application caught. Off by default: a handled exception is often deliberate. |
| `tackle.nightwatch.cooldown` | — | `86400` | Seconds to ignore a repeat delivery of the same issue. |
| `tackle.nightwatch.throttle` | — | `60,1` | The rate limit on the route. |
| `tackle.github.token` | `GITHUB_TOKEN` | — | The token the issue and pull-request tools read. |
| `tackle.github.repo` | `GITHUB_REPO` | — | The `owner/repo` slug. |
| `tackle.sentry.auth_token` | `SENTRY_AUTH_TOKEN` | — | The token the Sentry tool reads. |
| `tackle.sentry.org` | `SENTRY_ORG` | — | The Sentry organisation slug. |
| `tackle.sentry.project` | `SENTRY_PROJECT` | — | The Sentry project slug. |
| `tackle.mcp.tools` | — | a read-only set | The tools `php artisan tackle:mcp` exposes. It never serves a tool that prompts. |
| `tackle.install.*` | `TACKLE_INSTALL_*` | this fork's companion packages | Which packages `tackle:install` may require. Point them somewhere else, or `null` to hide an option. |

> Every environment key is also readable from `.env`, and every list is
> per-environment where it matters: `shell`, `artisan_allowlist` and
> `artisan_destructive` accept `local` / `staging` / `production` keys, or a
> flat list that applies everywhere.


## Local AI providers

Tackle runs against any OpenAI-compatible server — vLLM, LocalAI, llama.cpp,
LM Studio, Ollama's OpenAI endpoint, SGLang — on this machine or on the local
network. It notices by itself and adapts, because a local server is free, has
no key, has the context window of the model rather than of a cloud model, and
may need a minute to load that model before it answers anything.

~~~bash
php artisan tackle:local
~~~

The command looks for the well-known ports on loopback, for the servers
declared in `tackle.local.hosts`, and for the provider the application is already
configured to use. It prints what each server serves and whether its models can
call tools — a model that cannot call tools cannot drive the agent — and then
prints the configuration that selects one:

~~~text
AI_CODE_PROVIDER=openai-compatible
OPENAI_COMPATIBLE_URL=http://127.0.0.1:8000/v1
AI_CODE_MODEL=qwen3-8b
AI_CODE_LOCAL_CONTEXT=131072
~~~

Paste those into your `.env`, or let the command write them with `--write`. Nothing is
written unless you ask for it.

**What local mode changes**

| | Cloud | Local |
|---|---|---|
| Token pricing | the model's catalog rate | `0` — a local session cannot spend money, so the budget never aborts it |
| Context ceiling | `tackle.max_context_chars` (600000) | the window the server reports, or `tackle.local.context_chars` |
| Request timeout | 60s | `tackle.local.timeout` (300s), for a cold start |
| API key | required | not asked for |
| Compaction | 60000 characters | 40% of the real window |

The URL decides: a loopback address, a private range (Tailscale's included) or
a bare LAN name means the session is local. A public host never does, whatever
it happens to serve.

**Finding a server on the network**

The well-known loopback ports are probed on their own. A server on another
machine has to be declared, because sweeping a network is not something a
package should do on its own:

~~~php
'local' => [
    'hosts' => ['omarchy:13305'],
],
~~~

`tackle:health --local` lists what it can see, and `tackle:health` explains a local
provider that is not answering, has no model loaded, or is missing the one
the session is configured to use.

## Upgrading

Moving from an older release? See [UPGRADE.md](UPGRADE.md) — it covers the PHP
8.4 floor, the `laravel/ai` 1.x boundary, the token-usage change that
affects reported cost, and every behaviour change in the safety layer, with
the switch that moves it. The full history is in
[CHANGELOG.md](CHANGELOG.md).

## Contributing

```bash
composer install
./vendor/bin/pest    # run the test suite
./vendor/bin/pint    # format
```

Bug reports and pull requests are welcome on [GitHub](https://github.com/freddymx/laravel-tackle/issues).

## Security

If you discover a security issue, please email freddy@canariasnetworks.com rather than opening a public issue.

## Attribution

This package is a fork of [jordandalton/laravel-tackle](https://github.com/JordanDalton/laravel-tackle),
by Jordan Dalton, and is distributed under the same MIT licence. The fork
keeps the public surface intact — the `Tackle` namespace, the `ai:*` and
`tackle:*` commands, the `tackle.*` configuration keys, the
`tackle_healing_log` table and the `tackle-config` publish tag — so an
application already using the original switches over with one line:

```diff
-    "jordandalton/laravel-tackle": "^2.0",
+    "freddymx/laravel-tackle": "^2.0",
```

Nothing else changes: no code to touch, no configuration to rename, no
migration to run. A test pins that surface so it cannot drift by accident.

The companion packages are forks too, under the same vendor and retargeted
at this harness: `freddymx/laravel-tackle-remote` (the phone and browser
UI), `freddymx/tackle-codex` and `freddymx/tackle-grok` (the providers),
`freddymx/tackle-grokbot` (the Cursor webhooks) and
`freddymx/tackle-review` (the pull-request review Action). `tackle:install`
requires them by default; point `tackle.install.*` somewhere else, or set one
to null, if you would rather not.

## License

Laravel Tackle is open-sourced software licensed under the [MIT license](LICENSE.md).
