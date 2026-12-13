# Upgrade guide

How to move an application from an older Tackle release to the current one.

## From `jordandalton/laravel-tackle`

This package is a fork of
[jordandalton/laravel-tackle](https://github.com/JordanDalton/laravel-tackle)
by Jordan Dalton, distributed under the same MIT licence. It installs under its
own name:

```diff
-    "jordandalton/laravel-tackle": "^2.0",
+    "freddymx/laravel-tackle": "^2.0",
```

Nothing else changes. The namespace (`Tackle\`), the commands (`ai:*`,
`tackle:*`), the configuration keys (`tackle.*`), the table
(`tackle_healing_log`), the permissions file (`.tackle/permissions.json`) and
the publish tags (`tackle-config`, `tackle-migrations`, `tackle-stubs`) are
all where they were, so there is no code to touch, no configuration to rename
and no migration to run. A test pins that surface, so it cannot drift by
accident.

One thing to decide if you are moving: the companion packages that
`tackle:install` can require — the phone and browser UI, the Codex and xAI
providers, the Cursor webhooks and the pull-request review Action — live
outside this repository and are named by `tackle.install.*`. The defaults
point at the packages where they are published today; point them at your own
forks, or set one to null to remove the option.

## Local AI providers

If your application points `AI_CODE_PROVIDER` at a server you run — vLLM, LocalAI,
llama.cpp, LM Studio, or anything else that speaks the OpenAI-compatible
protocol — this release changes how that session behaves, because the package
now notices.

Three things used to happen, and all three were wrong for a local server:

- An unknown model was priced at Claude Sonnet rates, so the session aborted
  itself with `budget_exceeded` after a few hundred thousand input tokens. Local
  tokens are not priced at all now.
- The context ceiling was 600000 characters. A 32k-token local model rejects
  that. It is now the window the server reports, or `AI_CODE_LOCAL_CONTEXT`.
- The request timeout was 60 seconds. A server loading a 30B model needs
  longer, so it is now `AI_CODE_LOCAL_TIMEOUT` (300 seconds).

To find the servers you can reach:

~~~bash
php artisan tackle:local
~~~

Nothing is written to your `.env` unless you pass `--write`.

A cloud provider is unaffected: a public host is never treated as local,
whatever it happens to serve.

## To 2.x — PHP 8.4, Laravel 13, `laravel/ai` 1.x

This release moves Tackle onto the current Laravel AI stack. The changes below
are the ones that can affect an application.

### Requirements

| | Was | Now |
|---|---|---|
| **PHP** | 8.3+ | **8.4+** |
| **Laravel** | 12 or 13 | **12.62+ or 13.15+** |
| **laravel/ai** | `>=0.1 <0.11` | **`^1.6`** |

The Laravel floors are not arbitrary: `laravel/ai` 1.x requires
`illuminate/json-schema ^12.62|^13.15`, so Tackle inherits them.

### 1. Raise your PHP version

PHP 8.3 is no longer supported. On Herd, switch the site's PHP version in the
Herd dashboard; elsewhere, install 8.4 or 8.5 and point your FPM pool at it.

### 2. Raise `laravel/ai`

```bash
composer require "laravel/ai:^1.6"
```

`laravel/ai` 1.x is a hard boundary, not a soft one: it reshaped the `Agent`
contract (the `$prompt` parameter widened to `AgentInput|UserMessage|Decisions|string`)
and replaced the usage object. Tackle implements that contract directly, so a
mismatched version is a compile-time fatal at autoload, not a runtime warning.

If your application also uses the rest of the Laravel AI kit, upgrade them
together — `laravel/converse` requires `laravel/ai ^1.5`, `laravel/boost` ^2.0,
and `laravel/mcp` ^1.0:

```bash
composer require "laravel/boost:^2.0" "laravel/mcp:^1.0"
```

> **`laravel/mcp` below 1.0 now conflicts.** `laravel/ai` 1.x declares a conflict
> with `laravel/mcp <1.0`. Tackle serves its own MCP server
> (`php artisan tackle:mcp`) and does not depend on `laravel/mcp`, so it is
> unaffected — but an application that still installs `laravel/mcp` 0.x alongside
> Tackle will fail to resolve.

### 3. Token usage in reports changed shape

This is the one change that alters numbers you may have been recording.

`laravel/ai` 1.x reports `inputTokens` as the provider's **inclusive** total —
it already contains the prompt-cache tokens — where 0.x reported `promptTokens`
with the cache buckets counted separately. Tackle now normalises both shapes
before pricing them, so the three buckets it bills stay disjoint:

- `input_tokens` — fresh input only, billed at the full input rate
- `cache_read_tokens` — billed at ~10% of the input rate
- `cache_write_tokens` — billed at 1.25x the input rate

`total_input_tokens` and `cache_hit_rate` keep their meaning. If you compute
cost yourself from the raw numbers, use the three buckets above rather than
adding them to the inclusive provider total.

### 4. Custom agents: no change required

If you wrote your own agent against `Tackle\Contracts\CodingAgent`, it keeps
working. The `Agent` contract widened its `$prompt` parameter, but a child class
may widen a parameter type — Tackle's own agents declare `mixed` for exactly
this reason, and yours will do the same automatically.

The one thing to check is a custom agent that implements `stream()` against the
laravel/ai contract directly and types `$prompt` narrowly. Widen it to `mixed`,
or to the contract's own union.

### 5. Custom tools: no change required

`Laravel\Ai\Contracts\Tool` is unchanged. A tool that implements
`description()`, `schema()` and `handle()` keeps working untouched.

### 6. Custom conversation stores: no change required

`Laravel\Ai\Contracts\ConversationStore` changed shape in 1.x — it now takes
the agent class and a `UserMessage`, and stores the exception on failure. Tackle
does not implement or depend on this contract (its agents keep the transcript
in memory), so this only matters if your own code implements it directly.

### 7. The safety layer got stricter

This release hardened the boundaries in place. Nothing has to be configured —
the new checks are on by default — but a few of them change what an agent may
do, so it is worth knowing what they are.

| Change | What it means for you |
|---|---|
| **Tool output is redacted** | A credential that appears in a tool result is replaced with `[REDACTED]` before the model sees it. If the agent reports a value as redacted, that is the redactor working. |
| **Outbound GitHub bodies are redacted** | A pull-request body, review comment or issue body is scrubbed before it is published. |
| **Untrusted content is fenced** | Issue bodies, PR descriptions, review comments, Sentry/Telescope messages, log lines and exception messages arrive wrapped and labelled as data. Agents see the markers; if you read a raw tool result in a transcript, expect them. |
| **Commits are scanned** | A change that adds a credential is refused before the push. The refusal names the file and the kind of credential, never the value. |
| **`RunArtisan` no longer uses a shell** | A command with shell syntax (`;`, `&&`, `|`, `$`, backticks) is refused rather than executed. Split it into separate calls, or use `RunShell` — which is a shell, and is gated accordingly. |
| **The shell allowlist is checked per command part** | `php artisan; php artisan migrate:fresh` is two commands now, and both are checked. |
| **Package managers cannot run project code in `allowlist` mode** | `composer run-script`, `npm exec`, `npm run`, `npx` are refused when nobody is watching. Use an interactive session, or `shell=approve`. |
| **Protected paths ignore case** | `.ENV` is refused like `.env`, and `bootstrap/cache/` is protected because the framework executes what it finds there. |
| **`healing.mode = patch` needs an environment** | Auto-applying a heal merges into the working tree unattended, so it is now opt-in per environment: `tackle.healing.patch_environments`. Without it, a `patch` heal opens a pull request instead. |
| **The Nightwatch webhook has a delivery window** | A signed delivery older than `tackle.nightwatch.max_age` (300s) is ignored, and the route is rate-limited. Set `max_age` to `0` to disable the window. |
| **Destructive commands need a person** | Everything in `tackle.shell_destructive` and `tackle.artisan_destructive` — `rm -rf`, `git reset --hard`, `git push --force`, `migrate:fresh`, `db:wipe` — is refused unless a human confirms it at a terminal. The gate applies in every shell mode, `yolo` included: "no prompts" means no prompts for ordinary commands, not permission to destroy. |
| **`--yes` no longer approves a destructive command** | The flag auto-approves ordinary confirmations. It is not a person, so in an unattended run (`--yes`, `ai:run`, the healer, MCP) a destructive shell command, a destructive artisan command and a database write are refused rather than carried out. |
| **A destructive command is never remembered** | "Always allow" applies to ordinary commands only. A command that cannot be undone is asked about every time, and never written to `.tackle/permissions.json`. |
| **The command is not taken at face value** | `sudo rm -rf /`, `sudo -u www rm -rf /`, `xargs rm -rf`, `env FOO=1 rm -rf /`, `sh -c 'rm -rf /'` and `find . -exec rm {} \;` are matched as the destructive commands they are. |

Every one of these has a switch, so a boundary that gets in your way can be
moved rather than fought:

| Switch | Default | What it does |
|---|---|---|
| `tackle.guard.redaction.enabled` | `true` | Redacts credentials out of tool results and outbound GitHub bodies. |
| `tackle.guard.untrusted.enabled` | `true` | Fences third-party text so it arrives as data. |
| `tackle.guard.secret_scan.enabled` | `true` | Refuses a commit that adds a credential. |
| `tackle.shell_destructive` | a list | The destructive shell commands. Set it to `[]` to turn that gate off — only sensible when the agent runs inside a container that can be thrown away. |
| `tackle.artisan_destructive` | per environment | The destructive artisan commands. Now also covers `migrate:rollback` and `queue:flush` under `local`. |
| `tackle.healing.patch_environments` | `[]` | The environments where a `patch` heal may merge into the working tree unattended. |
| `tackle.nightwatch.max_age` | `300` | How old a signed webhook delivery may be before it is ignored. `0` disables the window. |

### After upgrading

```bash
composer update -W
php artisan optimize:clear
php artisan tackle:health --probe-provider
```

The health probe makes one minimal model request, which is the fastest way to
confirm the provider key and the `laravel/ai` install are both good.