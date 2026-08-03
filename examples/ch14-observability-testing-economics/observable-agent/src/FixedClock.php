<?php

declare(strict_types=1);

namespace AgenticAi\Ch14\ObservableAgent;

/**
 * Deterministic clock for tests: frozen until a test advances it, optionally
 * advancing by a fixed step on every read.
 *
 * The wall-clock guardrail test uses the auto-advance form to jump past
 * `MAX_WALL_CLOCK_MS` without a single millisecond of real waiting.
 */
final class FixedClock implements Clock
{
    private float $now;

    public function __construct(float $start = 0.0, private readonly float $stepMs = 0.0)
    {
        $this->now = $start;
    }

    public function nowMs(): float
    {
        $reading = $this->now;
        $this->now += $this->stepMs;

        return $reading;
    }

    public function advance(float $deltaMs): void
    {
        $this->now += $deltaMs;
    }
}
