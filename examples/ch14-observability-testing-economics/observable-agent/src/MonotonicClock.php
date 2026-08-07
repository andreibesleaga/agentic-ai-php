<?php

declare(strict_types=1);

namespace AgenticAi\Ch14\ObservableAgent;

/**
 * Production clock: **monotonic**, anchored to the Unix epoch once at construction.
 *
 * A budget guard measured against `microtime()` can be defeated by an NTP step
 * or a leap second; `hrtime()` cannot go backwards. For a guard whose whole job
 * is to be non-negotiable, that distinction is worth the one extra line.
 *
 * `hrtime()` alone counts from an arbitrary origin, though, and this clock also
 * stamps OpenTelemetry spans (see {@see Tracing\Tracer}), where a timestamp is
 * meant to be a real point in time — a collector cannot plot a span that claims
 * to have happened in 1970. So the epoch is read *once*, here, and every later
 * reading is that anchor plus a monotonic delta: absolute values a backend can
 * use, differences an NTP step cannot move. This is exactly what OTel's own
 * `SystemClock` does, minus its static reference time.
 */
final readonly class MonotonicClock implements Clock
{
    private const float NS_PER_MS = 1_000_000.0;

    private float $epochAnchorMs;

    public function __construct()
    {
        $this->epochAnchorMs = microtime(true) * 1000.0 - hrtime(true) / self::NS_PER_MS;
    }

    public function nowMs(): float
    {
        return $this->epochAnchorMs + hrtime(true) / self::NS_PER_MS;
    }
}
