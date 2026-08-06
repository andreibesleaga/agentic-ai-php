<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Application;

use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\ImageAnalysis;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\PipelineState;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\Port\ClinicalContextReader;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\Port\GeminiClient;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\Series;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\SeriesSummary;

/**
 * The fan-in half of the pipeline — port of `aggregate-series.use-case.ts`.
 *
 * Group every image result by its series, attach that series' clinical-context
 * note if one is readable, and ask the model for one synthesis per series.
 * Series with no image results produce no summary: the pipeline reports on what
 * it actually looked at.
 */
final readonly class AggregateSeries
{
    public function __construct(
        private GeminiClient $client,
        private ClinicalContextReader $contexts,
    ) {
    }

    /** @return list<SeriesSummary> one per series that produced image results */
    public function __invoke(PipelineState $state): array
    {
        $contextPaths = [];
        foreach ($state->series as $series) {
            $contextPaths[$series->seriesId] = $series->textContextPath;
        }

        $summaries = [];
        foreach ($this->groupBySeries($state->imageResults) as $seriesId => $analyses) {
            $summaries[] = $this->client->synthesizeSeries(
                (string) $seriesId,
                $analyses,
                $this->contexts->read($contextPaths[$seriesId] ?? null),
            );
        }

        return $summaries;
    }

    /**
     * Grouping preserves first-seen order, so the reports come out in the order
     * {@see Series} folders were scanned rather than in hash order.
     *
     * @param  list<ImageAnalysis>               $results
     * @return array<string, list<ImageAnalysis>>
     */
    private function groupBySeries(array $results): array
    {
        $grouped = [];
        foreach ($results as $result) {
            $grouped[$result->seriesId][] = $result;
        }

        return $grouped;
    }
}
