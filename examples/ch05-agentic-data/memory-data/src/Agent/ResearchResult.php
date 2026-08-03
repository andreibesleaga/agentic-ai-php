<?php

declare(strict_types=1);

namespace AgenticAi\Ch05\MemoryData\Agent;

use AgenticAi\Ch05\MemoryData\Ingestion\NormalizedIngestionResult;
use AgenticAi\Ch05\MemoryData\Llm\GeneratedBrief;
use AgenticAi\Ch05\MemoryData\Validation\AgentTelemetryEvent;
use AgenticAi\Ch05\MemoryData\Validation\EventType;
use AgenticAi\Ch05\MemoryData\Validation\ResearchBrief;

/** Everything one pass of the research pipeline produced. */
final readonly class ResearchResult
{
    /**
     * @param list<float>               $embedding
     * @param list<AgentTelemetryEvent> $telemetry
     */
    public function __construct(
        public NormalizedIngestionResult $ingestion,
        public GeneratedBrief $generated,
        public array $embedding,
        public array $telemetry,
    ) {
    }

    public function brief(): ResearchBrief
    {
        return $this->generated->brief;
    }

    /** The completion event, which is the one carrying the final token count. */
    public function completionEvent(): ?AgentTelemetryEvent
    {
        foreach ($this->telemetry as $event) {
            if ($event->eventType === EventType::TaskCompleted) {
                return $event;
            }
        }

        return null;
    }
}
