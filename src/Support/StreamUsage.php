<?php

namespace Tackle\Support;

/**
 * Normalises the token usage a completed stream reports.
 *
 * laravel/ai renamed and re-shaped its usage object in 1.x:
 *
 * - 0.x reported `Usage` with `promptTokens` / `completionTokens`, where
 *   `promptTokens` EXCLUDED the prompt-cache buckets. The cache counters were
 *   reported separately and were already disjoint from the fresh count.
 * - 1.x reports `TextUsage` with `inputTokens` / `outputTokens`, where
 *   `inputTokens` INCLUDES the cache buckets — the provider raw total.
 *
 * Tackle budget splits the bill into fresh input (full rate), cache reads
 * (about 10% of the input rate) and cache writes (1.25x), so it needs the
 * three buckets disjoint. Handing it the raw `inputTokens` alongside the
 * cache counters would bill every cached token twice — once at full rate and
 * once at its own rate — and inflate the reported cost.
 *
 * `TextUsage::uncachedInputTokens()` is the upstream helper for exactly this:
 * it subtracts the cache buckets back out of the inclusive total, recovering
 * the fresh count. On 0.x the fresh count is already `promptTokens`, so it is
 * used as-is.
 *
 * The shape is detected at runtime rather than by version string: the 0.x
 * class has `promptTokens`, the 1.x class does not. That keeps working if a
 * future release renames the class again, and it means one code path serves
 * the whole supported range.
 */
final class StreamUsage
{
    /**
     * The token counts a budget needs: fresh input, output, cache reads,
     * cache writes — each bucket disjoint from the others.
     *
     * @return array{input: int, output: int, cacheRead: int, cacheWrite: int}
     */
    public static function of(object $usage): array
    {
        // 1.x shape. Detected by the property rather than by the class, so a
        // plain Usage (which has the inclusive total but no cache buckets)
        // is handled too instead of silently reading zeros.
        if (property_exists($usage, 'inputTokens')) {
            $cacheRead = (int) ($usage->cacheReadInputTokens ?? 0);
            $cacheWrite = (int) ($usage->cacheWriteInputTokens ?? 0);

            // TextUsage::uncachedInputTokens() is the upstream helper for
            // this exact subtraction; fall back to doing it directly when
            // the plain Usage shape is what turned up.
            $fresh = method_exists($usage, 'uncachedInputTokens')
                ? $usage->uncachedInputTokens()
                : ((int) $usage->inputTokens) - $cacheRead - $cacheWrite;

            return [
                'input' => $fresh,
                'output' => (int) $usage->outputTokens,
                'cacheRead' => $cacheRead,
                'cacheWrite' => $cacheWrite,
            ];
        }

        // laravel/ai 0.x: promptTokens already excludes the cache buckets.
        return [
            'input' => (int) ($usage->promptTokens ?? 0),
            'output' => (int) ($usage->completionTokens ?? 0),
            'cacheRead' => (int) ($usage->cacheReadInputTokens ?? 0),
            'cacheWrite' => (int) ($usage->cacheWriteInputTokens ?? 0),
        ];
    }
}
