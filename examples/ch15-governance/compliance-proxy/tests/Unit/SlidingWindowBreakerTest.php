<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch15\ComplianceProxy\Unit;

use AgenticAi\Ch15\ComplianceProxy\Domain\CircuitBreakerState;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\Clock\FixedClock;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\Clock\MonotonicClock;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\SlidingWindowBreaker;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Port of `tests/unit/sliding-window-breaker.test.ts`.
 *
 * Vitest fakes the timers; here the clock is a constructor argument, so a
 * sixty-second window is exercised by calling `advance()` and the suite finishes
 * in microseconds. Nothing below reads the wall clock or sleeps.
 */
final class SlidingWindowBreakerTest extends TestCase
{
    #[Test]
    public function it_starts_closed(): void
    {
        self::assertSame(CircuitBreakerState::Closed, self::breaker(3, 60_000)->state());
    }

    #[Test]
    public function it_opens_only_once_the_failures_inside_the_window_reach_the_threshold(): void
    {
        $breaker = self::breaker(3, 60_000);

        $breaker->recordFailure();
        $breaker->recordFailure();
        self::assertSame(CircuitBreakerState::Closed, $breaker->state());

        $breaker->recordFailure();
        self::assertSame(CircuitBreakerState::Open, $breaker->state());
    }

    #[Test]
    public function it_stays_closed_while_the_failures_stay_below_the_threshold(): void
    {
        $breaker = self::breaker(5, 60_000);

        $breaker->recordFailure();
        $breaker->recordFailure();
        $breaker->recordFailure();

        self::assertSame(CircuitBreakerState::Closed, $breaker->state());
    }

    #[Test]
    public function it_recovers_by_itself_as_the_failures_age_out_of_the_window(): void
    {
        $clock = new FixedClock();
        $breaker = self::breaker(3, 10_000, $clock);
        $breaker->recordFailure();
        $breaker->recordFailure();
        $breaker->recordFailure();
        self::assertSame(CircuitBreakerState::Open, $breaker->state());

        $clock->advance(11_000);

        self::assertSame(CircuitBreakerState::Closed, $breaker->state());
    }

    #[Test]
    public function a_success_closes_the_breaker_once_the_old_failures_have_expired(): void
    {
        $clock = new FixedClock();
        $breaker = self::breaker(3, 60_000, $clock);
        $breaker->recordFailure();
        $breaker->recordFailure();
        $breaker->recordFailure();
        self::assertSame(CircuitBreakerState::Open, $breaker->state());

        $clock->advance(61_000);
        $breaker->recordSuccess();

        self::assertSame(CircuitBreakerState::Closed, $breaker->state());
    }

    #[Test]
    public function a_success_does_not_close_a_breaker_whose_failures_are_still_inside_the_window(): void
    {
        // Recovery is the window emptying, not a single good answer: one lucky
        // response must not reopen the tap on an upstream that is still failing.
        $breaker = self::breaker(2, 60_000);
        $breaker->recordFailure();
        $breaker->recordFailure();

        $breaker->recordSuccess();

        self::assertSame(CircuitBreakerState::Open, $breaker->state());
    }

    #[Test]
    public function it_does_not_count_expired_failures_toward_the_threshold(): void
    {
        $clock = new FixedClock();
        $breaker = self::breaker(3, 10_000, $clock);
        $breaker->recordFailure();
        $breaker->recordFailure();

        $clock->advance(11_000);
        $breaker->recordFailure();

        // Only one failure is inside the window.
        self::assertSame(CircuitBreakerState::Closed, $breaker->state());
    }

    #[Test]
    public function a_failure_exactly_on_the_window_boundary_has_already_aged_out(): void
    {
        $clock = new FixedClock();
        $breaker = self::breaker(1, 10_000, $clock);
        $breaker->recordFailure();
        self::assertSame(CircuitBreakerState::Open, $breaker->state());

        $clock->advance(10_000);

        self::assertSame(CircuitBreakerState::Closed, $breaker->state());
    }

    #[Test]
    public function the_production_clock_is_monotonic_and_never_steps_backwards(): void
    {
        // A wall clock corrected backwards by NTP would make a tripped breaker
        // look closed, which is why `hrtime()` is what production wires.
        $clock = new MonotonicClock();

        $first = $clock->nowMs();
        $second = $clock->nowMs();

        self::assertGreaterThanOrEqual($first, $second);
    }

    private static function breaker(int $threshold, float $windowMs, ?FixedClock $clock = null): SlidingWindowBreaker
    {
        return new SlidingWindowBreaker($threshold, $windowMs, $clock ?? new FixedClock());
    }
}
