<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Infrastructure\Clock;

use AgenticAi\Ch15\ComplianceProxy\Domain\Clock;

/**
 * The deterministic clock: frozen until a test advances it by hand.
 *
 * This is the whole reason the breaker and rate-limiter suites finish in
 * milliseconds while asserting behaviour over a 60-second window. The
 * TypeScript original reaches for `vi.useFakeTimers()`; injecting the clock does
 * the same job without patching a global.
 */
final class FixedClock implements Clock
{
    public function __construct(private float $now = 0.0)
    {
    }

    public function nowMs(): float
    {
        return $this->now;
    }

    public function advance(float $deltaMs): void
    {
        $this->now += $deltaMs;
    }
}
