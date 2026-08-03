<?php

declare(strict_types=1);

namespace AgenticAi\Ch05\MemoryData\Validation;

/**
 * Who emitted a telemetry event, and as part of what.
 *
 * The three id fields travel together everywhere, so they are one value
 * object rather than three parameters — which also keeps
 * {@see AgentTelemetryEvent} inside the repo's four-parameter limit. The wire
 * shape validated by the two telemetry lanes is unchanged: still flat
 * `eventId` / `agentId` / `workflowId` keys, exactly as in the TypeScript.
 */
final readonly class EventIdentity
{
    public function __construct(
        public string $eventId,
        public string $agentId,
        public string $workflowId,
    ) {
    }
}
