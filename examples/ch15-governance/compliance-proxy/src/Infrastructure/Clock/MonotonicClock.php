<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Infrastructure\Clock;

use AgenticAi\Ch15\ComplianceProxy\Domain\Clock;

/**
 * The production clock: `hrtime()` in milliseconds.
 *
 * Monotonic on purpose. The circuit breaker and the rate limiter compare
 * timestamps to a window, and a wall clock that steps backwards when NTP
 * corrects the host would make a tripped breaker look closed.
 */
final class MonotonicClock implements Clock
{
    private const float NANOSECONDS_PER_MILLISECOND = 1_000_000.0;

    public function nowMs(): float
    {
        return hrtime(true) / self::NANOSECONDS_PER_MILLISECOND;
    }
}
