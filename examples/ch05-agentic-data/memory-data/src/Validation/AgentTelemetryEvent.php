<?php

declare(strict_types=1);

namespace AgenticAi\Ch05\MemoryData\Validation;

/**
 * A validated telemetry event. Only {@see TelemetryIngestor} builds one, so
 * holding it means the event survived the firehose lane's checks.
 */
final readonly class AgentTelemetryEvent
{
    public function __construct(
        public EventIdentity $identity,
        public float $timestamp,
        public EventType $eventType,
        public AgentMetrics $metrics,
    ) {
    }
}
