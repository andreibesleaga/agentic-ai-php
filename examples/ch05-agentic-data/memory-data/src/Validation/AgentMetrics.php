<?php

declare(strict_types=1);

namespace AgenticAi\Ch05\MemoryData\Validation;

/** The four numbers carried by every telemetry event (§5.3). */
final readonly class AgentMetrics
{
    public function __construct(
        public float $cpuUsagePercent,
        public float $memoryConsumedKb,
        public float $tokensGenerated,
        public float $latencyMs,
    ) {
    }
}
