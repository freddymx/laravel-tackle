# Upgrade guide

How to move an application from an older Tackle release to the current one.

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

### After upgrading

```bash
composer update -W
php artisan optimize:clear
php artisan tackle:health --probe-provider
```

The health probe makes one minimal model request, which is the fastest way to
confirm the provider key and the `laravel/ai` install are both good.