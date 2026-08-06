<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure;

use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\Abnormality;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\ImageAnalysis;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\TemporalAnalysis;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\TrendItem;

/**
 * Value objects → the JSON the TypeScript original writes.
 *
 * Two rules, both inherited from `JSON.stringify` over the TypeScript
 * interfaces: keys are camelCase, and a field that is absent is *omitted*
 * rather than written as `null`. Enums serialise as their backing value, so
 * `"status": "success"` on disk is unchanged by PHP having modelled it as a
 * type.
 *
 * The mapping is written out longhand rather than reflected over. A report file
 * is this project's entire delivery mechanism; its shape deserves to be visible
 * in one place instead of emerging from a naming convention.
 */
final readonly class AnalysisJson
{
    /** @return array<string, mixed> */
    public function imageAnalysis(ImageAnalysis $analysis): array
    {
        return $this->withoutNulls([
            'imagePath' => $analysis->imagePath,
            'seriesId' => $analysis->seriesId,
            'status' => $analysis->status->value,
            'processedAt' => $analysis->processedAt,
            'errorMessage' => $analysis->errorMessage,
            'modality' => $analysis->modality,
            'anatomyRegion' => $analysis->anatomyRegion,
            'quality' => $analysis->quality?->value,
            'findings' => $analysis->findings,
            'abnormalities' => $analysis->abnormalities === null
                ? null
                : array_map(fn (Abnormality $a): array => $this->abnormality($a), $analysis->abnormalities),
            'summary' => $analysis->summary,
            'rawResponse' => $analysis->rawResponse,
            'disclaimer' => $analysis->disclaimer,
        ]);
    }

    /** @return array<string, mixed> */
    public function temporalAnalysis(TemporalAnalysis $evolution): array
    {
        return $this->withoutNulls([
            'seriesCount' => $evolution->seriesCount,
            'seriesIds' => $evolution->seriesIds,
            'progression' => $evolution->progression->value,
            'trends' => array_map(fn (TrendItem $t): array => $this->trend($t), $evolution->trends),
            'forecastedEvolution' => $evolution->forecastedEvolution,
            'treatmentRecommendations' => $evolution->treatmentRecommendations,
            'combinedReport' => $evolution->combinedReport,
            'processedAt' => $evolution->processedAt,
            'disclaimer' => $evolution->disclaimer,
        ]);
    }

    /**
     * `JSON.stringify(value, null, 2)`: two-space indent, no escaped slashes, no
     * `\uXXXX` escapes — the warning sign in the disclaimer has to survive the
     * round trip as itself.
     *
     * @param array<string, mixed> $payload
     */
    public function encode(array $payload): string
    {
        return json_encode(
            $payload,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        );
    }

    /** @return array<string, mixed> */
    private function abnormality(Abnormality $abnormality): array
    {
        return [
            'name' => $abnormality->name,
            'severity' => $abnormality->severity->value,
            'confidence' => $abnormality->confidence,
            'description' => $abnormality->description,
        ];
    }

    /** @return array<string, mixed> */
    private function trend(TrendItem $trend): array
    {
        return [
            'finding' => $trend->finding,
            'trend' => $trend->trend->value,
            'details' => $trend->details,
        ];
    }

    /**
     * @param  array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function withoutNulls(array $payload): array
    {
        return array_filter($payload, static fn (mixed $value): bool => $value !== null);
    }
}
