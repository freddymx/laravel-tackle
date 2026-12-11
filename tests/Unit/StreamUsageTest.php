<?php

use Laravel\Ai\Streaming\Events\StreamEnd;
use Tackle\Support\BudgetTracker;
use Tackle\Support\StreamUsage;
use Tackle\Tests\Fakes\FakeUsage;

// --------------------------------------------------------------------------
// Stream usage
// --------------------------------------------------------------------------
//
// The budget reads the token counts off the object a stream ends with, and
// laravel/ai changed that object in 1.x: the fresh-input count moved and the
// cache buckets became part of the reported total rather than a separate
// figure. The rename alone would have billed every cached token twice — once
// at the full input rate and once at its own rate — and the suite did not
// notice, because no test drove a stream end through the budget.

it('records the usage a completed stream reports', function () {
    $tracker = new BudgetTracker(10.00, 3.00, 15.00);

    $tracker->recordUsage(FakeUsage::make(1_000_000, 100_000, 1_000_000, 1_000_000));

    // fresh 3.00 + read 0.30 + write 3.75 + output 1.50 = 8.55
    expect(round($tracker->estimatedCost(), 4))->toBe(8.55)
        ->and($tracker->inputTokens())->toBe(1_000_000)
        ->and($tracker->outputTokens())->toBe(100_000)
        ->and($tracker->cacheReadTokens())->toBe(1_000_000)
        ->and($tracker->cacheWriteTokens())->toBe(1_000_000);
});

it('does not bill cached tokens twice', function () {
    // The provider reports ONE inclusive input total that contains the cache
    // buckets. If the budget charged that total at the full rate and then
    // charged the cache buckets again at their own rates, the bill would be
    // roughly double. A run with a warm cache is the common case, so this is
    // the assertion that keeps the reported cost honest.
    $tracker = new BudgetTracker(10.00, 3.00, 15.00);

    $tracker->recordUsage(FakeUsage::make(0, 0, 0, 1_000_000));

    // 1M cache reads at 10% of $3/MTok = $0.30, and nothing else.
    expect(round($tracker->estimatedCost(), 4))->toBe(0.30)
        ->and($tracker->inputTokens())->toBe(0)
        ->and($tracker->totalInputTokens())->toBe(1_000_000);
});

it('keeps the cache hit rate meaningful', function () {
    $tracker = new BudgetTracker(10.00, 3.00, 15.00);

    $tracker->recordUsage(FakeUsage::make(500_000, 0, 0, 500_000));

    // Half the input came from the cache. A total that double-counted the
    // cached half would report a much smaller ratio.
    expect(round($tracker->cacheHitRate(), 4))->toBe(0.5);
});

it('reads the usage off a stream end event', function () {
    // The path the commands actually take: the budget is fed from the
    // StreamEnd event, not from a hand-built usage object.
    $tracker = new BudgetTracker(10.00, 3.00, 15.00);

    $event = new StreamEnd(
        'e',
        'stop',
        FakeUsage::make(1_000_000, 100_000, 0, 0),
        0,
    );

    $tracker->recordUsage($event->usage);

    expect($tracker->inputTokens())->toBe(1_000_000)
        ->and($tracker->outputTokens())->toBe(100_000)
        ->and(round($tracker->estimatedCost(), 4))->toBe(4.50);
});

it('normalises the usage object into disjoint buckets', function () {
    $tokens = StreamUsage::of(FakeUsage::make(400, 50, 300, 200));

    expect($tokens)->toBe([
        'input' => 400,
        'output' => 50,
        'cacheRead' => 200,
        'cacheWrite' => 300,
    ]);
});

it('treats an unreported cache bucket as zero', function () {
    // Not every provider reports cache counters; a null must not become a
    // type error when it reaches the budget.
    $tracker = new BudgetTracker(10.00, 3.00, 15.00);

    $tracker->recordUsage(FakeUsage::make(1_000, 100));

    expect($tracker->cacheReadTokens())->toBe(0)
        ->and($tracker->cacheWriteTokens())->toBe(0)
        ->and($tracker->inputTokens())->toBe(1_000);
});
