<?php

declare(strict_types=1);

namespace AgenticAi\Ch03\PatternsSampler;

/**
 * Injectable clock (part of the Trace seam). Production uses
 * {@see RealClock} (`microtime`-based, monotonic-ish); tests inject
 * {@see FixedClock} so NO assertion ever depends on the wall clock.
 */
interface Clock
{
    /** Milliseconds, monotonically non-decreasing under RealClock. */
    public function nowMs(): float;
}
