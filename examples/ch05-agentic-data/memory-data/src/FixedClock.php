<?php

declare(strict_types=1);

namespace AgenticAi\Ch05\MemoryData;

/**
 * Deterministic clock: time frozen at `$instant`, and `advance()` when a test
 * genuinely wants age to pass.
 *
 * Tests keep the interesting number visible in the test body — "store at T,
 * retrieve at T + 3600 s" — rather than hiding it in a ticking fixture.
 */
final class FixedClock implements Clock
{
    private float $instant;

    public function __construct(float $instant)
    {
        $this->instant = $instant;
    }

    public function nowMs(): float
    {
        return $this->instant;
    }

    /** Move the frozen instant forward by `$deltaMs` milliseconds. */
    public function advance(float $deltaMs): void
    {
        $this->instant += $deltaMs;
    }
}
