<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\Support;

use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\AnalysisStatus;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\ImageAnalysis;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\ImageQuality;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\ProgressionStatus;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\SeriesSummary;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\TemporalAnalysis;

/**
 * Well-formed domain values, so a test only has to state the field it cares
 * about. Everything here is deterministic and uses {@see FrozenClock::FIXED_NOW}.
 */
final readonly class Builders
{
    public const string RAW_RESPONSE =
        "### 1. Image Type & Region\nModality: X-ray\n"
        . "### 4. Patient-Friendly Explanation\nLooks clear.";

    public static function analysis(
        string $imagePath,
        string $seriesId,
        AnalysisStatus $status = AnalysisStatus::Success,
    ): ImageAnalysis {
        if ($status === AnalysisStatus::Error) {
            return new ImageAnalysis(
                imagePath: $imagePath,
                seriesId: $seriesId,
                status: AnalysisStatus::Error,
                processedAt: FrozenClock::FIXED_NOW,
                errorMessage: 'API failed',
            );
        }

        return new ImageAnalysis(
            imagePath: $imagePath,
            seriesId: $seriesId,
            status: AnalysisStatus::Success,
            processedAt: FrozenClock::FIXED_NOW,
            modality: 'X-ray',
            anatomyRegion: 'Chest',
            quality: ImageQuality::Good,
            findings: ['Normal lung fields', 'No acute abnormalities'],
            abnormalities: [],
            summary: 'Routine chest x-ray, no abnormalities visualised.',
            rawResponse: self::RAW_RESPONSE,
        );
    }

    public static function summary(string $seriesId, bool $textContextUsed = false): SeriesSummary
    {
        return new SeriesSummary(
            seriesId: $seriesId,
            imageCount: 1,
            successCount: 1,
            failureCount: 0,
            consistentFindings: ['Normal lung fields'],
            discrepancies: [],
            primaryDiagnosis: 'Normal',
            differentialDiagnoses: [],
            confidenceLevel: 'High',
            textContextUsed: $textContextUsed,
            report: "# Series {$seriesId}\n\nRoutine.",
            processedAt: FrozenClock::FIXED_NOW,
        );
    }

    /** @param list<string> $seriesIds */
    public static function temporal(
        ProgressionStatus $progression = ProgressionStatus::SingleSeries,
        array $seriesIds = ['series_1'],
    ): TemporalAnalysis {
        return new TemporalAnalysis(
            seriesCount: count($seriesIds),
            seriesIds: $seriesIds,
            progression: $progression,
            trends: [],
            forecastedEvolution: 'Only one series available; no temporal trend.',
            treatmentRecommendations: [],
            combinedReport: "# Combined diagnostic report\n\nSingle series, no trend.",
            processedAt: FrozenClock::FIXED_NOW,
        );
    }
}
