<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain;

/**
 * Everything the pipeline has accumulated so far — the TypeScript original's
 * `GraphState`, as an immutable value object.
 *
 * The graph adapter converts NeuronAI's `WorkflowState` (a string-keyed bag of
 * `mixed`) into this on the way *into* a use case, so nothing in `Application/`
 * ever sees a framework type. `with*()` returns a new instance rather than
 * mutating, which is what makes it safe to hand the same state to several
 * parallel branches.
 *
 * @SuppressWarnings("PHPMD.ExcessiveParameterList") — the accumulator the whole
 * pipeline threads through; every field is one stage's output.
 */
final readonly class PipelineState
{
    /**
     * @param list<Series>        $series
     * @param list<ImageAnalysis> $imageResults
     * @param list<SeriesSummary> $seriesResults
     * @param list<string>        $reportPaths
     */
    public function __construct(
        public string $inputDir,
        public string $outputDir,
        public array $series = [],
        public array $imageResults = [],
        public array $seriesResults = [],
        public ?TemporalAnalysis $evolutionResult = null,
        public ?string $rootContextText = null,
        public array $reportPaths = [],
    ) {
    }

    /** @param list<ImageAnalysis> $imageResults */
    public function withImageResults(array $imageResults): self
    {
        return $this->copy(imageResults: $imageResults);
    }

    /** @param list<SeriesSummary> $seriesResults */
    public function withSeriesResults(array $seriesResults): self
    {
        return $this->copy(seriesResults: $seriesResults);
    }

    public function withEvolutionResult(TemporalAnalysis $evolutionResult): self
    {
        return $this->copy(evolutionResult: $evolutionResult);
    }

    /** @param list<string> $reportPaths */
    public function withReportPaths(array $reportPaths): self
    {
        return $this->copy(reportPaths: $reportPaths);
    }

    /** How many images the scan found, across every series. */
    public function totalImages(): int
    {
        return array_sum(array_map(static fn (Series $series): int => count($series->imagePaths), $this->series));
    }

    public function successCount(): int
    {
        return count(array_filter($this->imageResults, static fn (ImageAnalysis $a): bool => $a->isSuccess()));
    }

    public function failureCount(): int
    {
        return count($this->imageResults) - $this->successCount();
    }

    /**
     * The one place the constructor is re-called, so adding a field means
     * touching two lines instead of six.
     *
     * @param list<ImageAnalysis>|null $imageResults
     * @param list<SeriesSummary>|null $seriesResults
     * @param list<string>|null        $reportPaths
     */
    private function copy(
        ?array $imageResults = null,
        ?array $seriesResults = null,
        ?TemporalAnalysis $evolutionResult = null,
        ?array $reportPaths = null,
    ): self {
        return new self(
            inputDir: $this->inputDir,
            outputDir: $this->outputDir,
            series: $this->series,
            imageResults: $imageResults ?? $this->imageResults,
            seriesResults: $seriesResults ?? $this->seriesResults,
            evolutionResult: $evolutionResult ?? $this->evolutionResult,
            rootContextText: $this->rootContextText,
            reportPaths: $reportPaths ?? $this->reportPaths,
        );
    }
}
