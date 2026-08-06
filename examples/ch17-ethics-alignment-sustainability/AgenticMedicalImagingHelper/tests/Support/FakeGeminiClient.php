<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\Support;

use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\ImageAnalysis;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\ImageRef;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\Port\GeminiClient;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\ProgressionStatus;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\SeriesSummary;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\TemporalAnalysis;
use Closure;

/**
 * Implements the whole use-case port.
 *
 * Each operation defaults to a well-formed result and can be replaced per test;
 * every call is recorded. Injecting this is what lets the end-to-end tests run
 * the real graph, the real use cases and the real report writer without GD, the
 * Gemini SDK, or a network stack.
 */
final class FakeGeminiClient implements GeminiClient
{
    /** @var list<ImageRef> */
    public array $analyzeImageCalls = [];

    /** @var list<array{seriesId: string, analyses: list<ImageAnalysis>, context: string|null}> */
    public array $synthesizeSeriesCalls = [];

    /** @var list<array{summaries: list<SeriesSummary>, context: string|null}> */
    public array $analyzeEvolutionCalls = [];

    public function __construct(
        private readonly ?Closure $analyzeImageFn = null,
        private readonly ?Closure $synthesizeSeriesFn = null,
        private readonly ?Closure $analyzeEvolutionFn = null,
    ) {
    }

    public function analyzeImage(ImageRef $image): ImageAnalysis
    {
        $this->analyzeImageCalls[] = $image;

        if ($this->analyzeImageFn instanceof Closure) {
            return ($this->analyzeImageFn)($image);
        }

        return Builders::analysis($image->imagePath, $image->seriesId);
    }

    /** @param list<ImageAnalysis> $analyses */
    public function synthesizeSeries(string $seriesId, array $analyses, ?string $textContext): SeriesSummary
    {
        $this->synthesizeSeriesCalls[] = [
            'seriesId' => $seriesId,
            'analyses' => $analyses,
            'context' => $textContext,
        ];

        if ($this->synthesizeSeriesFn instanceof Closure) {
            return ($this->synthesizeSeriesFn)($seriesId, $analyses, $textContext);
        }

        return Builders::summary($seriesId, $textContext !== null && $textContext !== '');
    }

    /** @param list<SeriesSummary> $summaries */
    public function analyzeEvolution(array $summaries, ?string $rootContext): TemporalAnalysis
    {
        $this->analyzeEvolutionCalls[] = ['summaries' => $summaries, 'context' => $rootContext];

        if ($this->analyzeEvolutionFn instanceof Closure) {
            return ($this->analyzeEvolutionFn)($summaries, $rootContext);
        }

        return Builders::temporal(
            count($summaries) <= 1 ? ProgressionStatus::SingleSeries : ProgressionStatus::Stable,
            array_map(static fn (SeriesSummary $s): string => $s->seriesId, $summaries),
        );
    }
}
