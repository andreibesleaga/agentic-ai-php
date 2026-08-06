<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain;

/**
 * What the lightweight parsers managed to pull out of one model response.
 *
 * Deliberately thin: modality, the "Key Findings" bullets, the patient-friendly
 * paragraph, and the untouched response. Everything else the report shows is
 * the raw text, because a regex over prose is a summary aid, not a clinical
 * data extraction — and pretending otherwise is exactly the failure mode
 * Chapter 17 warns about.
 */
final readonly class ExtractedFindings
{
    /** @param list<string> $findings */
    public function __construct(
        public string $rawResponse,
        public ?string $modality = null,
        public array $findings = [],
        public ?string $summary = null,
    ) {
    }
}
