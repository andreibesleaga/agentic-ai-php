<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch05\MemoryData\Support;

use AgenticAi\Ch05\MemoryData\Clock;

/**
 * Advances a fixed step on every read. Still fully deterministic — it just
 * lets "elapsed time" be non-zero without any test touching the wall clock.
 */
final class TickingClock implements Clock
{
    private float $now;

    public function __construct(float $start, private readonly float $stepMs = 100.0)
    {
        $this->now = $start;
    }

    public function nowMs(): float
    {
        $reading = $this->now;
        $this->now += $this->stepMs;

        return $reading;
    }
}
