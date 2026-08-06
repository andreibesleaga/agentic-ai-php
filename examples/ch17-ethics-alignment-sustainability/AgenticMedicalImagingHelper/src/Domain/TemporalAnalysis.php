<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain;

/**
 * The cross-series comparison: the only output in this project that claims
 * anything about change over time.
 *
 * With one series there is nothing to compare, and the honest answer is
 * {@see ProgressionStatus::SingleSeries} plus a sentence saying why — not a
 * hedged trend. {@see singleSeries()} is that answer, made hard to get wrong.
 *
 * @SuppressWarnings("PHPMD.ExcessiveParameterList") — the published output
 * contract; see {@see ImageAnalysis} for the same reasoning.
 */
final readonly class TemporalAnalysis
{
    public const string SINGLE_SERIES_NOTICE =
        'Only one series available — temporal analysis requires multiple sessions.';

    /**
     * @param list<string>    $seriesIds
     * @param list<TrendItem> $trends
     * @param list<string>    $treatmentRecommendations
     */
    public function __construct(
        public int $seriesCount,
        public array $seriesIds,
        public ProgressionStatus $progression,
        public array $trends,
        public string $forecastedEvolution,
        public array $treatmentRecommendations,
        public string $combinedReport,
        public string $processedAt,
        public string $disclaimer = Disclaimer::TEXT,
    ) {
    }

    /** No comparison was possible, and the report says so instead of guessing. */
    public static function singleSeries(SeriesSummary $only, string $processedAt): self
    {
        return new self(
            seriesCount: 1,
            seriesIds: [$only->seriesId],
            progression: ProgressionStatus::SingleSeries,
            trends: [],
            forecastedEvolution: self::SINGLE_SERIES_NOTICE,
            treatmentRecommendations: [],
            combinedReport: $only->report,
            processedAt: $processedAt,
        );
    }
}
