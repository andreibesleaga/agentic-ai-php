<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain;

/**
 * The fan-in result: every image of one series, synthesised into one report.
 *
 * `imageCount` / `successCount` / `failureCount` are kept even when they are
 * equal, because a reader of the Markdown has to be able to see that two of
 * five images never made it — a summary drawn from three images is a different
 * claim from one drawn from five.
 *
 * @SuppressWarnings("PHPMD.ExcessiveParameterList") — the published output
 * contract; see {@see ImageAnalysis} for the same reasoning.
 */
final readonly class SeriesSummary
{
    /**
     * @param list<string> $consistentFindings
     * @param list<string> $discrepancies
     * @param list<string> $differentialDiagnoses
     */
    public function __construct(
        public string $seriesId,
        public int $imageCount,
        public int $successCount,
        public int $failureCount,
        public array $consistentFindings,
        public array $discrepancies,
        public string $primaryDiagnosis,
        public array $differentialDiagnoses,
        public string $confidenceLevel,
        public bool $textContextUsed,
        public string $report,
        public string $processedAt,
        public ?string $textContextPath = null,
        public string $disclaimer = Disclaimer::TEXT,
    ) {
    }
}
