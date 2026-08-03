<?php

declare(strict_types=1);

namespace AgenticAi\Ch05\MemoryData\Ingestion;

/**
 * Uniform contract returned from every ingestion backend (§5.2).
 *
 * Agents consume this shape regardless of the original source: a scraped web
 * page, a parsed PDF, or — as in this demo — content the model itself
 * generated. Mirrors the `NormalizedIngestionResult` interface from the
 * TypeScript `src/types.ts`, with the three provenance fields grouped into
 * {@see IngestionSource}.
 */
final readonly class NormalizedIngestionResult
{
    /** @param array<string, string> $metadata */
    public function __construct(
        public IngestionSource $source,
        public string $rawMarkdown,
        public float $extractionTimestamp,
        public array $metadata = [],
    ) {
    }
}
