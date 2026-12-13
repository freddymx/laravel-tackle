# Local AI providers — design

Date: 2026-12-13
Status: approved

## Problem

Tackle assumes a cloud provider. `tackle.provider` defaults to `anthropic`, `tackle.model` to
`claude-sonnet-4-6`, and the package documents local models as an afterthought ("for local
models, set both prices to 0"). Three concrete failures follow:

1. **The budget aborts local sessions.** `BudgetTracker` resolves rates from `ModelCatalog` and
   falls back to Claude Sonnet rates ($3/$15 per Mtok) for any model it does not know. A
   local model such as `qwen3-8b` therefore bills as if it were Anthropic: the session aborts
   with `budget_exceeded` after roughly 330k input tokens, on hardware that costs nothing
   per token.
2. **The context ceiling is a cloud ceiling.** `tackle.max_context_chars` defaults to 600000.
   A local model with an 8k-32k token window rejects that as an over-long context, and the
   server answers with a bare 400 that says nothing about the cause.
3. **Cold starts outlast the timeout.** The `openai-compatible` gateway defaults to a 60s
   request timeout. A server loading a 30B model on first request needs longer, and the run
   dies on a timeout rather than on a cold model.

## Goal

Make Tackle first-class for providers that run on the user's own machine or LAN, over any
OpenAI-compatible server (vLLM, LocalAI, llama.cpp/Lemonade, LM Studio, Ollama's OpenAI
endpoint, SGLang, Jan).

Three pillars:

1. **Detection** — find running local servers, list their models, and configure Tackle for them.
2. **Local mode** — when the configured provider points at a local endpoint, Tackle adapts
   itself automatically.
3. **Diagnosis** — `tackle:health` explains local state and local failures specifically.

## Decisions

| Decision | Choice | Why |
|---|---|---|
| Scope | Detection + configuration + automatic local mode | A preset alone leaves the pricing, context and timeout traps in place |
| Backends | Generic OpenAI-compatible only | One protocol covers every server in the list; native drivers would multiply the surface for no extra reach |
| Network | Loopback and LAN | The common home-server case is a second machine, not the same box |
| Activation | Automatic, by URL | No switch to remember; a loopback or private URL is what "local" means |
| Environment file | Print by default, `--write` to apply | The package never mutates an application's `.env` today; `tackle:install` prints instructions the same way |
| Provider written | `openai-compatible` | The driver is keyless when the key is blank and posts to `chat/completions` relative to the base URL |

## Architecture

`tackle.local.*` config + the active provider URL
    -> `LocalMode::active()`
        -> config overrides applied in `TackleServiceProvider::packageRegistered()`
            -> pricing 0, context ceiling, compaction threshold, provider model default

`tackle:local`
    -> `LocalDiscovery` (parallel probe of candidates)
        -> `LocalEndpoint` (URL parsing and classification)
        -> `LocalModels` (ids and context window)
        -> `LocalCapabilities` (tool-calling support)
    -> prints `.env` lines, or applies them with `--write`

### Components

| Class | Responsibility |
|---|---|
| `SupportLocalEndpoint` | URL to host, port, normalised base with `/v1`, `isLoopback()`, `isPrivate()` |
| `SupportLocalDiscovery` | Parallel candidate probe; accepts only `data[].id` shaped responses |
| `SupportLocalServer` | DTO: url, models, latency |
| `SupportLocalModels` | Model ids and context window (`context_length`, `max_model_len`, `n_ctx`) |
| `SupportLocalCapabilities` | Whether the server accepts tool calling |
| `SupportLocalMode` | `active()`, `contextChars()`, `timeout()` and the effects they imply |
| `CommandsLocalCommand` | `tackle:local` |

### Local classification

Loopback: `127.0.0.0/8`, `::1`, `localhost`, any `*.localhost` name.
Private: RFC1918 (`10/8`, `172.16/12`, `192.168/16`), CGNAT `100.64/10` (Tailscale),
link-local `169.254/16`, IPv6 `fc00::/7` and `fe80::/10`, and hostnames without a dot
(a bare LAN name such as `omarchy`).

A public hostname or public IP is never local, whatever it serves.

### Effects of local mode

| Concern | Cloud | Local |
|---|---|---|
| Pricing | `ModelCatalog` rates | 0 — the budget never aborts a session that costs nothing |
| Context ceiling | `max_context_chars` (600000) | the model's real window, else `tackle.local.context_chars` |
| Request timeout | 60s (gateway default) | `tackle.local.timeout` (300s), for cold starts |
| API key | required | optional; `ProviderCredentials` stops demanding one |
| Compaction | fixed 60000 chars | derived from the real context window |
| Provider model default | from the app's `config/ai.php` | resolved in-process from `tackle.model`, so the app's file needs no edit |

Prompt caching is already a no-op outside Anthropic, so local mode does not touch it.

### Command surface

`php artisan tackle:local`

- Discovers candidates: the well-known loopback ports (8000 vLLM, 8080 LocalAI, 1234
  LM Studio, 11434 Ollama, 13305 llama.cpp/Lemonade, 5000, 8081), the hosts declared in
  `tackle.local.hosts`, and the URL already present in the environment.
- Probes `GET {base}/models` in parallel with a short timeout; a response is a server only
  when it carries `data[].id`.
- Reports server, models, tool-calling support and context window.
- `--url` and `--model` for non-interactive use; `--write` applies the `.env` lines.

### Configuration

`'local' => [
    'endpoints' => [],
    'hosts' => [],
    'ports' => [8000, 8080, 1234, 11434, 13305, 5000, 8081],
    'timeout' => env('AI_CODE_LOCAL_TIMEOUT', 300),
    'context_chars' => env('AI_CODE_LOCAL_CONTEXT'),
    'probe_timeout' => 2,
]`

### Error handling

Each failure gets its own remedy instead of a bare exception:

- connection refused — the server is not running
- 404 on the model — the server does not have that model loaded
- no tool calling — the model cannot drive the agent's tools
- response is not OpenAI-compatible — the endpoint speaks another protocol
- nothing found — no candidate answered, with the list of URLs that were tried

## Testing

- `LocalEndpoint`: loopback, RFC1918, CGNAT, Tailscale, IPv6, bare LAN names, `/v1`
  normalisation, public addresses that must not be treated as local.
- `LocalDiscovery`: with `Http::fake`, accepting and rejecting responses, candidate
  assembly, parallel probing.
- `LocalModels` and `LocalCapabilities`: context-window keys and tool-call detection.
- `LocalMode`: each of the five effects, active and inactive.
- `LocalCommand`: output, non-interactive run, idempotent `--write`, preservation of the
  rest of the `.env`.
- `tackle:health`: the local section.

## Out of scope

- Native per-vendor drivers (Ollama, LM Studio).
- Blind sweeps of LAN ranges; only declared hosts are probed.
- Any GUI.
- Changing the public API: namespace `Tackle`, the existing commands and configuration
  keys stay as they are. One command and one config section are added, and
  `PackageCompatibilityTest` pins the new surface the way it pinned the old one.
