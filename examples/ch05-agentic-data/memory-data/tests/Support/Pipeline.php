<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch05\MemoryData\Support;

use AgenticAi\Ch05\MemoryData\Agent\ResearchAgent;
use AgenticAi\Ch05\MemoryData\Clock;
use AgenticAi\Ch05\MemoryData\Ingestion\TopicIngestor;
use AgenticAi\Ch05\MemoryData\Llm\OfflineLlm;
use AgenticAi\Ch05\MemoryData\Validation\FastTelemetryValidator;
use AgenticAi\Ch05\MemoryData\Validation\TelemetryIngestor;

/** Wires the offline pipeline around an injected clock. Test wiring only. */
final class Pipeline
{
    public function __construct(private readonly Clock $clock)
    {
    }

    public function agent(): ResearchAgent
    {
        return new ResearchAgent(
            new OfflineLlm(),
            new TopicIngestor($this->clock),
            new TelemetryIngestor(new FastTelemetryValidator()),
            $this->clock,
        );
    }
}
