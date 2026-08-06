<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Application;

use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\PipelineState;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\Port\GeminiClient;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\TemporalAnalysis;

/**
 * The temporal use case — port of `analyze-evolution.use-case.ts`.
 *
 * Compares every series summary collected so far, passing along the optional
 * root-level context file: the patient-level notes that sit beside the series
 * folders rather than inside one.
 */
final readonly class AnalyzeEvolution
{
    public function __construct(private GeminiClient $client)
    {
    }

    public function __invoke(PipelineState $state): TemporalAnalysis
    {
        return $this->client->analyzeEvolution($state->seriesResults, $state->rootContextText);
    }
}
