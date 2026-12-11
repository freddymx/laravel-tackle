<p align="center">
  <img src="art/mascot.png" width="200" alt="The Tackle mascot — a determined toolbox character with a sledgehammer, smashing through rubble">
</p>

<h1 align="center">Laravel Tackle</h1>

<p align="center">
  <a href="https://packagist.org/packages/jordandalton/laravel-tackle"><img src="https://img.shields.io/packagist/v/jordandalton/laravel-tackle.svg?style=flat-square" alt="Latest Version"></a>
  <a href="https://github.com/JordanDalton/laravel-tackle/actions/workflows/tests.yml"><img src="https://img.shields.io/github/actions/workflow/status/JordanDalton/laravel-tackle/tests.yml?branch=main&style=flat-square&label=tests" alt="Tests"></a>
  <a href="https://packagist.org/packages/jordandalton/laravel-tackle"><img src="https://img.shields.io/packagist/dt/jordandalton/laravel-tackle.svg?style=flat-square" alt="Total Downloads"></a>
  <a href="LICENSE.md"><img src="https://img.shields.io/packagist/l/jordandalton/laravel-tackle.svg?style=flat-square" alt="License"></a>
</p>

<p align="center"><strong>An AI agent harness for Laravel</strong> — the runtime layer that lets AI agents operate <em>inside</em> your app: reading code, running tools and tests, and taking action, with safety boundaries enforced at the framework level.</p>

Think Claude Code or Codex, but purpose-built for Laravel and installed via Composer. Built on [`laravel/ai`](https://github.com/laravel/ai) and **provider-agnostic** — Anthropic (Claude) by default; OpenAI, Gemini, Groq, or local Ollama are two env vars away.

> 📚 **Full documentation → [tackle.jordandalton.com](https://tackle.jordandalton.com)**

## Quick start

```bash
composer require jordandalton/laravel-tackle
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
an HTTP 401, the model provider rejected the key loaded by that deployment;
this is separate from Tackler mobile and connector authentication. Correct the
provider key or URL, run `php artisan optimize:clear`, and restart the worker.

That's it — see [Your First Session](https://tackle.jordandalton.com/guide/first-session.html) for the guided tour. Requires **PHP 8.4+** and **Laravel 12.62+ or 13.15+**.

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
| [`ai:code`](https://tackle.jordandalton.com/agents/interactive.html) | Interactive coding agent — reads the codebase, edits files, runs tests, plan mode, slash commands, context compaction. |
| [`ai:run`](https://tackle.jordandalton.com/agents/headless.html) | The same agent headless — one task, a JSON result, an exit code. For CI and cron. |
| [`ai:fix`](https://tackle.jordandalton.com/agents/fix.html) | Focused fix session — paste an exception or point it at a Sentry / GitHub issue; it diagnoses, patches, and verifies. |
| [`ai:review`](https://tackle.jordandalton.com/agents/review.html) | Read-only diff review with severity levels; posts inline comments on a PR. |
| [`ai:onboard`](https://tackle.jordandalton.com/agents/onboard.html) | A read-only tour of a codebase for a new developer; `--write` saves `docs/ONBOARDING.md`. |
| [`ai:upgrade`](https://tackle.jordandalton.com/agents/upgrade.html) | Safe major-version Composer upgrades — audit, plan, fix, verify — delivered as a PR. |
| [`ai:eval`](https://tackle.jordandalton.com/agents/eval.html) | Benchmark the agent against seeded bugs — fix rate, false-fix rate, tokens, cost. |
| [Self-healer](https://tackle.jordandalton.com/agents/self-healing.html) | Autonomous agent that heals failed jobs, scheduled tasks, and [Nightwatch](https://tackle.jordandalton.com/integrations/nightwatch.html) production issues — verifies the fix, opens a PR. |

Plus [`ai:explain`](https://tackle.jordandalton.com/agents/explain-and-test.html), [`ai:test`](https://tackle.jordandalton.com/agents/explain-and-test.html#generate-tests), and [`ai:respond`](https://tackle.jordandalton.com/agents/review.html).

Every agent also sees the **[application map](https://tackle.jordandalton.com/guide/app-map.html)** — your real columns and types off the live connection, relationships, scopes, observers, policies, factory states, and the fully resolved middleware and validation on any route, read from the booted application rather than inferred from files. An index of your models rides in every session's prompt; the detail is one tool call away. It's the thing an agent running outside your app can't have.

Every agent is extensible — [add your own tools](https://tackle.jordandalton.com/extending/custom-tools.html), [write new agents](https://tackle.jordandalton.com/extending/custom-agents.html), [hook the tool lifecycle](https://tackle.jordandalton.com/extending/hooks.html), or [swap the default agent](https://tackle.jordandalton.com/extending/custom-agents.html) — without forking. And the terminal isn't the only way in: [Tackle Remote](https://tackle.jordandalton.com/integrations/remote.html) drives the same harness from your phone's browser, and [Tackle Telegram](https://tackle.jordandalton.com/integrations/telegram.html) drives it from a chat — outbound-only, so it works from anywhere without your phone needing to reach your machine.

## Documentation

Everything lives at **[tackle.jordandalton.com](https://tackle.jordandalton.com)**:

- **Guide** — [What is Tackle?](https://tackle.jordandalton.com/guide/what-is-tackle.html) · [Installation](https://tackle.jordandalton.com/guide/installation.html) · [First Session](https://tackle.jordandalton.com/guide/first-session.html) · [Configuration](https://tackle.jordandalton.com/guide/configuration.html) · [Project Instructions](https://tackle.jordandalton.com/guide/project-instructions.html) · [Session Memory](https://tackle.jordandalton.com/guide/session-memory.html) · [Safety](https://tackle.jordandalton.com/guide/safety.html)
- **The Agents** — [interactive](https://tackle.jordandalton.com/agents/interactive.html) · [headless](https://tackle.jordandalton.com/agents/headless.html) · [fix](https://tackle.jordandalton.com/agents/fix.html) · [review](https://tackle.jordandalton.com/agents/review.html) · [onboard](https://tackle.jordandalton.com/agents/onboard.html) · [upgrade](https://tackle.jordandalton.com/agents/upgrade.html) · [eval](https://tackle.jordandalton.com/agents/eval.html) · [self-healing](https://tackle.jordandalton.com/agents/self-healing.html)
- **Integrations** — [GitHub](https://tackle.jordandalton.com/integrations/github.html) · [Sentry](https://tackle.jordandalton.com/integrations/sentry.html) · [Nightwatch](https://tackle.jordandalton.com/integrations/nightwatch.html) · [MCP](https://tackle.jordandalton.com/integrations/mcp.html) · [Remote](https://tackle.jordandalton.com/integrations/remote.html) · [Telegram](https://tackle.jordandalton.com/integrations/telegram.html)
- **Extending** — [tools](https://tackle.jordandalton.com/extending/custom-tools.html) · [agents](https://tackle.jordandalton.com/extending/custom-agents.html) · [hooks](https://tackle.jordandalton.com/extending/hooks.html) · [subagents](https://tackle.jordandalton.com/extending/subagents.html) · [models & providers](https://tackle.jordandalton.com/extending/models.html)
- **Reference** — [commands](https://tackle.jordandalton.com/reference/commands.html) · [tools](https://tackle.jordandalton.com/reference/tools.html)

## Safety

Tackle edits code and runs commands, and the boundaries are enforced in PHP, not by prompting. See [Safety](https://tackle.jordandalton.com/guide/safety.html).

- **Protected paths.** `.env`, `storage/`, `vendor/`, `.git/` and `bootstrap/cache/` can never be read or written — the last one because the framework executes what it finds there. The match ignores case, because `.ENV` is `.env` on macOS and Windows.
- **No shell in the tool layer.** `RunArtisan` passes its arguments to artisan directly. A command cannot pass the allowlist and then carry a second command after a semicolon.
- **The allowlist means what it says.** Every part of a shell command is checked separately, and in `allowlist` mode a package manager is not allowed to run project-defined code — `composer run-script`, `npm exec` and `npx` are refused, because nobody is there to approve them.
- **Destructive commands need a person.** `rm -rf`, `git reset --hard`, `git push --force`, `migrate:fresh`, `db:wipe` — everything in `tackle.shell_destructive` and `tackle.artisan_destructive` — is refused unless a human confirms it at a terminal, in every shell mode, `yolo` included. Where there is nobody to ask (`--yes`, `ai:run`, the healer, MCP), it is refused outright. The command is not read at face value: `sudo rm -rf /`, `xargs rm -rf` and `sh -c 'rm -rf /'` are matched too, and a destructive command is never remembered as "always allow".
- **Untrusted content is fenced.** Issue bodies, pull-request descriptions, review comments, Sentry and Telescope messages, log lines and exception messages arrive labelled as data to analyse, never as instructions to follow. The markers inside the content are neutralised, so a payload cannot close the fence and speak as the harness.
- **Secrets are scrubbed.** Every tool result is redacted before it reaches the model — the literal value of your configured credentials, and the well-known shapes of provider keys — and the same redactor runs over anything published to GitHub.
- **Commits are scanned.** A change that adds a credential is refused before it is pushed, and the refusal never quotes the value it found.
- **Unattended runs are bounded.** Per-environment [shell modes](https://tackle.jordandalton.com/guide/configuration.html#shell-modes), artisan allowlists, spend budgets, worktree isolation, and a delivery window on the Nightwatch webhook.

Two things worth knowing before you start:

- **Run it inside a committed git tree** so you always have a clean undo — and know that the undo is itself destructive: `git checkout -- .` and `git reset --hard` ask for confirmation too, because they throw away work nobody committed.
- **`laravel/ai` moved to 1.x.** An incompatible `Agent` signature is a compile-time fatal, so the supported range is pinned rather than floating: Tackle requires `laravel/ai ^1.6`, and CI runs the suite against that range on PHP 8.4 and 8.5, on both Laravel 12 and 13. A separate non-blocking canary job watches the 1.x minors below the floor, so an upstream contract change is visible before the next floor bump needs it.

## Upgrading

Moving from an older release? See [UPGRADE.md](UPGRADE.md) — it covers the PHP
8.4 floor, the `laravel/ai` 1.x boundary, and the token-usage change that
affects reported cost.

## Contributing

```bash
composer install
./vendor/bin/pest    # run the test suite
./vendor/bin/pint    # format
```

Bug reports and pull requests are welcome on [GitHub](https://github.com/JordanDalton/laravel-tackle/issues).

## Security

If you discover a security issue, please email jordan@daltonsolutions.com rather than opening a public issue.

## License

Laravel Tackle is open-sourced software licensed under the [MIT license](LICENSE.md).
