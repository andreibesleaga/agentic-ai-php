<?php

declare(strict_types=1);

namespace AgenticAi\Ch05\MemoryData\Ingestion;

use AgenticAi\Ch05\MemoryData\Clock;

/**
 * Simplified `AgenticIngestionOrchestrator` (§5.2).
 *
 * The production version routes to FireCrawl or LlamaParse depending on the
 * source type. Here the model itself generates the normalised content, so no
 * extra API keys are needed — but the point survives the simplification:
 * *every* backend, however different, returns the one
 * {@see NormalizedIngestionResult} shape, and nothing downstream knows or
 * cares which one ran.
 */
final readonly class TopicIngestor
{
    public function __construct(private Clock $clock)
    {
    }

    public function ingest(string $topic): NormalizedIngestionResult
    {
        $slug = preg_replace('/\s+/', '-', strtolower($topic)) ?? strtolower($topic);

        return new NormalizedIngestionResult(
            source: new IngestionSource('topic:' . $slug, ContentType::Generated),
            rawMarkdown: "# Research Topic: {$topic}\n\nInitiating structured research pipeline...",
            extractionTimestamp: $this->clock->nowMs(),
            metadata: ['topic' => $topic, 'pipelineStep' => 'ingestion'],
        );
    }
}
