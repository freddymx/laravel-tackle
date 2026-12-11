<?php

namespace Tackle\Tests\Fakes;

use Laravel\Ai\Responses\Data\TextUsage;
use Laravel\Ai\Responses\Data\Usage;

/**
 * Builds the usage object a stream ends with.
 *
 * Tests care about three disjoint buckets — fresh input, output, and the two
 * cache counters — and must not have to know how laravel/ai reports them.
 * That differs by version: 0.x `Usage` counted the cache buckets apart from
 * the fresh input and took the cache counters in (write, read) order, while
 * 1.x `TextUsage` folds them into one inclusive total and takes them in
 * (read, write) order.
 *
 * This factory takes the intent — fresh input, output, cache write, cache
 * read — and produces whichever shape the installed laravel/ai expects.
 */
final class FakeUsage
{
    public static function make(
        int $input = 0,
        int $output = 0,
        int $cacheWrite = 0,
        int $cacheRead = 0,
    ): object {
        if (class_exists(TextUsage::class)) {
            // 1.x: inputTokens is the inclusive total, so the cache buckets
            // have to be added back in for the number to round-trip.
            return new TextUsage(
                inputTokens: $input + $cacheWrite + $cacheRead,
                outputTokens: $output,
                cacheReadInputTokens: $cacheRead,
                cacheWriteInputTokens: $cacheWrite,
            );
        }

        // 0.x: promptTokens already excludes the cache buckets, and the
        // constructor takes the cache counters in (write, read) order.
        return new Usage(
            $input,
            $output,
            $cacheWrite,
            $cacheRead,
        );
    }
}
