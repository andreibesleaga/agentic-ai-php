<?php

declare(strict_types=1);

namespace AgenticAi\Ch14\ObservableAgent\Tracing;

/**
 * A point-in-time annotation on a span — OTel's `addEvent`.
 *
 * This example records exactly one: `circuit-breaker.degrade`, which is the
 * moment §14.4.2's breaker fires. An event rather than a log line because it
 * belongs to the trace: you want to see it *inside* the run it changed.
 */
final readonly class SpanEvent
{
    /** @param array<string, string|int|float|bool> $attributes */
    public function __construct(
        public string $name,
        public array $attributes = [],
    ) {
    }
}
