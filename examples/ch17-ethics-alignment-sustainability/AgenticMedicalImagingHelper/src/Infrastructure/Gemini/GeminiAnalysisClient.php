<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\Gemini;

use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\ImageAnalysis;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\ImageRef;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\Port\GeminiClient;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\SeriesSummary;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\TemporalAnalysis;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\IsoTimestamp;
use Throwable;

/**
 * The use-case seam: the three {@see GeminiClient} operations over one
 * {@see VisionModel} — port of the TypeScript's `createGeminiClient`.
 *
 * **None of them raises.** A failed image becomes a `status: error` analysis; a
 * failed synthesis becomes an error sentence inside the report. That is not
 * defensive coding, it is the delivery contract: a half-analysed series still
 * has to produce files a clinician can read, each carrying the disclaimer.
 */
final readonly class GeminiAnalysisClient implements GeminiClient
{
    /** The confidence label the TypeScript original hard-codes on every summary. */
    public const string DEFAULT_CONFIDENCE = 'Medium';

    public function __construct(
        private VisionModel $model,
        private IsoTimestamp $clock,
        private ImagePreparer $images = new ImagePreparer(),
        private ResponseParser $parser = new ResponseParser(),
    ) {
    }

    public function analyzeImage(ImageRef $image): ImageAnalysis
    {
        $processedAt = $this->clock->now();

        try {
            $prepared = $this->images->prepare($image->imagePath);
            $raw = $this->model->generate(PromptLibrary::IMAGE_ANALYSIS_PROMPT, $prepared);
        } catch (Throwable $error) {
            // A bad file fails one image, not the batch. The message is recorded
            // in that image's JSON so a reviewer can see exactly what was skipped.
            return ImageAnalysis::failed($image, $processedAt, $error->getMessage());
        }

        return ImageAnalysis::analysed($image, $processedAt, $this->parser->parse($raw));
    }

    /** @param list<ImageAnalysis> $analyses */
    public function synthesizeSeries(string $seriesId, array $analyses, ?string $textContext): SeriesSummary
    {
        $processedAt = $this->clock->now();
        $successful = array_values(array_filter($analyses, static fn (ImageAnalysis $a): bool => $a->isSuccess()));

        $prompt = PromptLibrary::seriesPrompt(
            $seriesId,
            count($analyses),
            $this->joinAnalyses($successful),
            $textContext,
        );
        $report = $this->generateOr($prompt, 'Series synthesis failed');

        return new SeriesSummary(
            seriesId: $seriesId,
            imageCount: count($analyses),
            successCount: count($successful),
            failureCount: count($analyses) - count($successful),
            consistentFindings: [],
            discrepancies: [],
            primaryDiagnosis: $this->parser->diagnosis($report),
            differentialDiagnoses: [],
            confidenceLevel: self::DEFAULT_CONFIDENCE,
            textContextUsed: $textContext !== null && $textContext !== '',
            report: $report,
            processedAt: $processedAt,
        );
    }

    /** @param list<SeriesSummary> $summaries */
    public function analyzeEvolution(array $summaries, ?string $rootContext): TemporalAnalysis
    {
        $processedAt = $this->clock->now();

        if (count($summaries) === 1) {
            return TemporalAnalysis::singleSeries($summaries[0], $processedAt);
        }

        $prompt = PromptLibrary::evolutionPrompt(count($summaries), $this->joinSummaries($summaries), $rootContext);
        $combined = $this->generateOr($prompt, 'Evolution analysis failed');

        return new TemporalAnalysis(
            seriesCount: count($summaries),
            seriesIds: array_map(static fn (SeriesSummary $s): string => $s->seriesId, $summaries),
            progression: $this->parser->progression($combined),
            trends: [],
            forecastedEvolution: '',
            treatmentRecommendations: [],
            combinedReport: $combined,
            processedAt: $processedAt,
        );
    }

    /**
     * A text-only call whose failure becomes the report itself.
     *
     * The broad catch is the same deliberate arm as {@see SafeVisionModel}'s —
     * except here the degraded output is a reviewable sentence rather than
     * canned prose, because a synthesis that never ran must not look like one
     * that did.
     */
    private function generateOr(string $prompt, string $failurePrefix): string
    {
        try {
            return $this->model->generate($prompt);
        } catch (Throwable $error) {
            return $failurePrefix . ': ' . $error->getMessage();
        }
    }

    /** @param list<ImageAnalysis> $successful */
    private function joinAnalyses(array $successful): string
    {
        $blocks = [];
        foreach ($successful as $index => $analysis) {
            $blocks[] = '**Image ' . ($index + 1) . "** ({$analysis->imagePath}):\n" . ($analysis->rawResponse ?? '');
        }

        return implode("\n\n---\n\n", $blocks);
    }

    /** @param list<SeriesSummary> $summaries */
    private function joinSummaries(array $summaries): string
    {
        $blocks = [];
        foreach ($summaries as $index => $summary) {
            $blocks[] = '**Series ' . ($index + 1) . ": {$summary->seriesId}**\n" . $summary->report;
        }

        return implode("\n\n---\n\n", $blocks);
    }
}
