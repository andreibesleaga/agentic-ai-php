<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure;

use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\Exception\FileScanException;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\PipelineState;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\TemporalAnalysis;

/**
 * Report writer — port of `infrastructure/report-writer.ts`.
 *
 * Mirrors the input tree under the output directory and writes three kinds of
 * artefact: per-image JSON, per-series Markdown, and the combined evolution
 * report.
 *
 * Nothing is auto-actioned anywhere in this project. Plain files that a
 * qualified professional reads *are* the delivery mechanism — which is why
 * every one of them carries the disclaimer, and why this class has no notion of
 * sending, alerting or escalating.
 */
final readonly class ReportWriter
{
    public function __construct(
        private AnalysisJson $json = new AnalysisJson(),
        private MarkdownReports $markdown = new MarkdownReports(),
    ) {
    }

    /**
     * Write every report for `$state` and return the paths written, in order.
     *
     * @return list<string>
     */
    public function write(PipelineState $state): array
    {
        $outputDir = $state->outputDir;
        $this->makeDirectory($outputDir);
        $written = [];

        foreach ($state->imageResults as $analysis) {
            $seriesDir = $outputDir . DIRECTORY_SEPARATOR . $analysis->seriesId;
            $this->makeDirectory($seriesDir);
            $imageName = pathinfo($analysis->imagePath, PATHINFO_FILENAME);
            $path = $seriesDir . DIRECTORY_SEPARATOR . $imageName . '_analysis.json';
            $this->put($path, $this->json->encode($this->json->imageAnalysis($analysis)));
            $written[] = $path;
        }

        foreach ($state->seriesResults as $summary) {
            $seriesDir = $outputDir . DIRECTORY_SEPARATOR . $summary->seriesId;
            $this->makeDirectory($seriesDir);
            $path = $seriesDir . DIRECTORY_SEPARATOR . 'series_summary.md';
            $this->put($path, $this->markdown->series($summary));
            $written[] = $path;
        }

        if ($state->evolutionResult instanceof TemporalAnalysis) {
            $written = [...$written, ...$this->writeEvolution($outputDir, $state->evolutionResult)];
        }

        return $written;
    }

    /** @return list<string> */
    private function writeEvolution(string $outputDir, TemporalAnalysis $evolution): array
    {
        $jsonPath = $outputDir . DIRECTORY_SEPARATOR . 'evolution_analysis.json';
        $this->put($jsonPath, $this->json->encode($this->json->temporalAnalysis($evolution)));

        $markdownPath = $outputDir . DIRECTORY_SEPARATOR . 'combined_diagnostic_report.md';
        $this->put($markdownPath, $this->markdown->combined($evolution));

        return [$jsonPath, $markdownPath];
    }

    private function makeDirectory(string $path): void
    {
        if (is_dir($path)) {
            return;
        }

        if (!@mkdir($path, 0o777, true) && !is_dir($path)) {
            throw new FileScanException("Cannot create output directory: {$path}");
        }
    }

    private function put(string $path, string $contents): void
    {
        if (@file_put_contents($path, $contents) === false) {
            throw new FileScanException("Cannot write report: {$path}");
        }
    }
}
