<?php

namespace Tackle\Support;

/**
 * Whether the configured provider runs on the user's own machine, and what
 * that changes.
 *
 * A local server is free, needs no key, has a context window the size of
 * the model rather than the size of a cloud model's marketing, and may need
 * a minute to load that model before it answers anything.
 *
 * Tackle adapts to all four on its own. A session that dies on a budget it
 * cannot incur, on a context the model does not have, or on a cold start is
 * the worst possible outcome for someone running their own model — and all
 * three happen by default when a local model is used with cloud settings.
 */
class LocalMode
{
    /**
     * The request timeout laravel/ai uses when nothing else says otherwise.
     */
    public const DEFAULT_TIMEOUT = 60;

    /**
     * Chars per token, the same estimate the budget tracker uses.
     */
    public const CHARS_PER_TOKEN = 4;

    /**
     * The share of the context window the session keeps in play before it
     * compacts the conversation.
     */
    private const COMPACTION_SHARE = 0.4;

    /**
     * Whether the configured provider is a server the user runs.
     */
    public static function active(): bool
    {
        return self::providerEndpoint() !== null;
    }

    /**
     * The configured provider, when it is a local server.
     */
    public static function providerEndpoint(): ?LocalEndpoint
    {
        $provider = (string) config('tackle.provider', 'anthropic');
        $url = config("ai.providers.{$provider}.url");

        if (! is_string($url) || $url === '') {
            return null;
        }

        $endpoint = LocalEndpoint::fromUrl($url);

        return $endpoint?->isLocal() === true ? $endpoint : null;
    }

    public static function providerUrl(): ?string
    {
        return self::providerEndpoint()?->base();
    }

    /**
     * The context window the session may fill, in characters.
     *
     * The application's own setting wins, so a user who knows their model
     * does not have to accept the estimate. Otherwise the configured
     * fallback applies — deliberately smaller than the cloud ceiling, since
     * a local model usually has a small window.
     */
    public static function contextChars(): ?int
    {
        $configured = config('tackle.local.context_chars');

        if (is_numeric($configured) && (int) $configured > 0) {
            return (int) $configured;
        }

        $tokens = (int) config('tackle.local.default_context_tokens', 16384);

        return $tokens > 0 ? $tokens * self::CHARS_PER_TOKEN : null;
    }

    /**
     * The request timeout a local server can live with.
     */
    public static function timeout(): int
    {
        return (int) config('tackle.local.timeout', 300);
    }

    /**
     * Applies the local adjustments to the running configuration.
     *
     * Called before anything is resolved, so the budget tracker, the agents
     * and the commands all see the adapted values.
     */
    public static function apply(): void
    {
        if (! self::active()) {
            return;
        }

        // A local server cannot charge for tokens. Pricing an unknown model
        // at Claude Sonnet rates aborts a session that costs nothing at all.
        if (config('tackle.pricing.input_per_mtok') === null
            && config('tackle.pricing.output_per_mtok') === null) {
            config([
                'tackle.pricing.input_per_mtok' => 0.0,
                'tackle.pricing.output_per_mtok' => 0.0,
            ]);
        }

        $ceiling = self::contextChars();

        if ($ceiling === null) {
            return;
        }

        // Never raise a limit the application set; only lower it to what the
        // model can actually hold.
        config([
            'tackle.max_context_chars' => min((int) config('tackle.max_context_chars', 600_000), $ceiling),
            'tackle.compaction.threshold_chars' => min(
                (int) config('tackle.compaction.threshold_chars', 60_000),
                (int) floor($ceiling * self::COMPACTION_SHARE),
            ),
        ]);
    }
}
