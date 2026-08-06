<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain;

/**
 * One medical image, analysed — or one medical image whose analysis failed.
 *
 * Both outcomes are this same value object; {@see AnalysisStatus} says which.
 * A failure is data rather than an exception, so one unreadable file cannot
 * abort a patient's whole series.
 *
 * Every optional field really is optional, because an errored analysis has none
 * of them, and the report writer omits nulls so the JSON on disk matches the
 * TypeScript original's `JSON.stringify` output field for field.
 *
 * `disclaimer` is last and defaulted: an analysis without one is
 * unconstructable, which is how the TypeScript's non-optional field is
 * expressed in PHP.
 *
 * @SuppressWarnings("PHPMD.ExcessiveParameterList") — this is the DTO the
 * chapter prints. Splitting it into sub-objects would change the JSON shape
 * that the TypeScript and Python ports also write.
 */
final readonly class ImageAnalysis
{
    /**
     * @param list<string>      $findings
     * @param list<Abnormality> $abnormalities
     */
    public function __construct(
        public string $imagePath,
        public string $seriesId,
        public AnalysisStatus $status,
        public string $processedAt,
        public ?string $errorMessage = null,
        public ?string $modality = null,
        public ?string $anatomyRegion = null,
        public ?ImageQuality $quality = null,
        public ?array $findings = null,
        public ?array $abnormalities = null,
        public ?string $summary = null,
        public ?string $rawResponse = null,
        public string $disclaimer = Disclaimer::TEXT,
    ) {
    }

    /** A model response that came back and parsed. */
    public static function analysed(ImageRef $image, string $processedAt, ExtractedFindings $extracted): self
    {
        return new self(
            imagePath: $image->imagePath,
            seriesId: $image->seriesId,
            status: AnalysisStatus::Success,
            processedAt: $processedAt,
            modality: $extracted->modality,
            findings: $extracted->findings,
            summary: $extracted->summary,
            rawResponse: $extracted->rawResponse,
        );
    }

    /**
     * A recorded failure. It still carries the disclaimer, because a JSON file
     * saying "this image could not be analysed" is a clinical artefact too.
     */
    public static function failed(ImageRef $image, string $processedAt, string $errorMessage): self
    {
        return new self(
            imagePath: $image->imagePath,
            seriesId: $image->seriesId,
            status: AnalysisStatus::Error,
            processedAt: $processedAt,
            errorMessage: $errorMessage,
        );
    }

    public function isSuccess(): bool
    {
        return $this->status === AnalysisStatus::Success;
    }
}
