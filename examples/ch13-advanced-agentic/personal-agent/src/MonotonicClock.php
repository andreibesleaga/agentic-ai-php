<?php

declare(strict_types=1);

namespace AgenticAi\Ch13\PersonalAgent;

/**
 * The production clock: `hrtime()`, the only monotonic source PHP offers.
 *
 * This is the single file in the example allowed to read real time, which is
 * what makes the "no wall clock in logic or assertions" rule checkable by
 * grepping for the class name rather than by reading every method.
 */
final readonly class MonotonicClock implements MillisecondClock
{
    private const float NANOSECONDS_PER_MILLISECOND = 1_000_000.0;

    public function nowMs(): float
    {
        return hrtime(true) / self::NANOSECONDS_PER_MILLISECOND;
    }
}
