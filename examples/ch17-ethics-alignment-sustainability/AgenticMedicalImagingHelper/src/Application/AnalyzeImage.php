<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Application;

use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\ImageAnalysis;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\ImageRef;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\Port\GeminiClient;

/**
 * Analyse a single medical image — port of `analyze-image.use-case.ts`.
 *
 * One line of orchestration, kept as its own use case because it is the unit
 * the graph fans out over: every parallel branch in the workflow adapter lands
 * exactly here.
 *
 * It always returns an {@see ImageAnalysis}. A failure arrives as
 * `status: error`, never as an exception, so one bad image cannot abort a
 * patient's whole series.
 */
final readonly class AnalyzeImage
{
    public function __construct(private GeminiClient $client)
    {
    }

    public function __invoke(ImageRef $image): ImageAnalysis
    {
        return $this->client->analyzeImage($image);
    }
}
