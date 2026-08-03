<?php

declare(strict_types=1);

namespace AgenticAi\Ch14\ObservableAgent;

/**
 * Production clock: **monotonic**, not wall-clock.
 *
 * A budget guard measured against `microtime()` can be defeated by an NTP
 * step or a leap second; `hrtime()` cannot go backwards. For a guard whose
 * whole job is to be non-negotiable, that distinction is worth the one extra
 * line.
 */
final class MonotonicClock implements Clock
{
    private const float NS_PER_MS = 1_000_000.0;

    public function nowMs(): float
    {
        return hrtime(true) / self::NS_PER_MS;
    }
}
