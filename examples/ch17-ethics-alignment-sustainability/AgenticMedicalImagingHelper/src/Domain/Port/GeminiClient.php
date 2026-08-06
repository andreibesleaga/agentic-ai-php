<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\Port;

use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\ImageAnalysis;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\ImageRef;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\SeriesSummary;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\TemporalAnalysis;

/**
 * The three model-backed operations the use cases are allowed to call.
 *
 * **No method here raises.** A failure arrives as data — a `status: error`
 * analysis, or an error sentence inside a report — because a half-finished
 * analysis still has to produce reviewable files.
 *
 * The TypeScript original declares this interface next to its implementation in
 * `infrastructure/`, and gets away with it because `import type` is erased at
 * compile time. In PHP a `use` is real, so the port lives in the innermost ring
 * where `Application/` and `Infrastructure/` both point *inward* at it and
 * neither points at the other. That is the whole reason the end-to-end tests can
 * inject a fake model client without loading GD, the Gemini SDK, or a single
 * line of network code.
 *
 * The name keeps the TypeScript and Python ports' name so the three read as one
 * design, even though the interface itself says nothing about Gemini.
 */
interface GeminiClient
{
    public function analyzeImage(ImageRef $image): ImageAnalysis;

    /** @param list<ImageAnalysis> $analyses */
    public function synthesizeSeries(string $seriesId, array $analyses, ?string $textContext): SeriesSummary;

    /** @param list<SeriesSummary> $summaries */
    public function analyzeEvolution(array $summaries, ?string $rootContext): TemporalAnalysis;
}
