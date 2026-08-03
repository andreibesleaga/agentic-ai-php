<?php

declare(strict_types=1);

namespace AgenticAi\Ch05\MemoryData\Ingestion;

/**
 * Where a normalised document came from, and how much the backend trusts its
 * own extraction.
 *
 * The TypeScript interface keeps `sourceId`, `contentType` and the optional
 * `confidenceScore` flat; grouping the three provenance fields here keeps
 * {@see NormalizedIngestionResult} within this repo's four-parameter limit and
 * puts "which backend produced this, and how sure was it" in one place.
 */
final readonly class IngestionSource
{
    public function __construct(
        public string $id,
        public ContentType $contentType,
        public ?float $confidenceScore = null,
    ) {
    }
}
