<?php

declare(strict_types=1);

namespace AgenticAi\Ch03\PatternsSampler;

/** Deterministic clock for tests: advances by a fixed step on every call. */
final class FixedClock implements Clock
{
    private float $current;

    public function __construct(
        float $start = 0.0,
        private readonly float $step = 10.0,
    ) {
        $this->current = $start;
    }

    public function nowMs(): float
    {
        $now = $this->current;
        $this->current += $this->step;

        return $now;
    }
}
