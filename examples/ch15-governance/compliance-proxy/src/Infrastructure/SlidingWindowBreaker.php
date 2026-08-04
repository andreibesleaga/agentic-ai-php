<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Infrastructure;

use AgenticAi\Ch15\ComplianceProxy\Domain\CircuitBreaker;
use AgenticAi\Ch15\ComplianceProxy\Domain\CircuitBreakerState;
use AgenticAi\Ch15\ComplianceProxy\Domain\Clock;

/**
 * Sliding-window circuit breaker, adapted from Chapter 9's `kaiban-distributed`.
 *
 * Opens when the failure count *inside the window* reaches the threshold, and
 * recovers by itself as old failures age out — there is no timer and no
 * half-open state to reason about. Kept hand-written on purpose: this primitive
 * is one of Chapter 15's lessons, and a library would hide the ten lines that
 * are the lesson. (`symfony/rate-limiter` 8.x, the closest fit, also requires
 * PHP ≥ 8.4.1 while this repository's floor is 8.3.)
 *
 * The one deliberate change from the TypeScript original: the clock is injected
 * instead of `Date.now()` being called inline.
 */
final class SlidingWindowBreaker implements CircuitBreaker
{
    /** @var list<float> Timestamps, in clock milliseconds, of failures still inside the window. */
    private array $failures = [];

    private CircuitBreakerState $state = CircuitBreakerState::Closed;

    public function __construct(
        private readonly int $threshold,
        private readonly float $windowMs,
        private readonly Clock $clock,
    ) {
    }

    public function recordSuccess(): void
    {
        $this->pruneOld();
        $this->reconsider();
    }

    public function recordFailure(): void
    {
        $this->failures[] = $this->clock->nowMs();
        if ($this->state === CircuitBreakerState::Closed && count($this->failures) >= $this->threshold) {
            $this->state = CircuitBreakerState::Open;
        }
    }

    public function state(): CircuitBreakerState
    {
        $this->pruneOld();
        $this->reconsider();

        return $this->state;
    }

    /** Close again once the surviving failures no longer reach the threshold. */
    private function reconsider(): void
    {
        if ($this->state === CircuitBreakerState::Open && count($this->failures) < $this->threshold) {
            $this->state = CircuitBreakerState::Closed;
        }
    }

    private function pruneOld(): void
    {
        $cutoff = $this->clock->nowMs() - $this->windowMs;
        $this->failures = array_values(array_filter(
            $this->failures,
            static fn (float $timestamp): bool => $timestamp > $cutoff,
        ));
    }
}
