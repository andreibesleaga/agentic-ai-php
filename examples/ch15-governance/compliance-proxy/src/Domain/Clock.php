<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Domain;

/**
 * The injectable monotonic clock — a domain *port*, not a clock reading.
 *
 * The TypeScript original calls `Date.now()` inside the circuit breaker and
 * fakes timers in its tests. Here the breaker and the rate limiter are handed a
 * clock instead, so nothing in this project waits for real time to pass and no
 * assertion depends on the wall clock. Production wires a monotonic source,
 * which cannot jump backwards when NTP corrects the machine.
 */
interface Clock
{
    /** Milliseconds since an arbitrary fixed origin. Monotonically non-decreasing. */
    public function nowMs(): float;
}
