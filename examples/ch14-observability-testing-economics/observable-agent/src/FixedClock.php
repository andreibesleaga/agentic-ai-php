<?php

declare(strict_types=1);

namespace AgenticAi\Ch14\ObservableAgent;

/**
 * Deterministic clock for tests: frozen until a test advances it, optionally
 * advancing by a fixed step on every read.
 *
 * The wall-clock guardrail test uses the auto-advance form to jump past
 * `MAX_WALL_CLOCK_MS` without a single millisecond of real waiting.
 *
 * It starts at 1 ms rather than at 0 because zero is a sentinel downstream: the
 * OpenTelemetry SDK reads a zero start timestamp as "none supplied" and
 * substitutes its own clock (see {@see Tracing\Tracer::nowNanos()}, which
 * defends against it a second time). A fake clock should still read like a
 * clock.
 */
final class FixedClock implements Clock
{
    public const float START_MS = 1.0;

    private float $now;

    public function __construct(float $start = self::START_MS, private readonly float $stepMs = 0.0)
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
