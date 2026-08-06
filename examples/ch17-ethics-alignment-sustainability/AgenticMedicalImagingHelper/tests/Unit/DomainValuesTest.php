<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\Unit;

use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\AnalysisStatus;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\ClinicalContext;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\Exception\FileScanException;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\Exception\ImageAnalysisException;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\Exception\MedicalImagingError;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\Exception\MissingApiKeyException;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\ExtractedFindings;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\ImageFormat;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\ImageRef;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\PipelineState;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\ProgressionStatus;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\Series;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\TemporalAnalysis;
use AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\Support\Builders;
use AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\Support\FrozenClock;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/** The domain's value objects, enums and typed failures. *
 * @SuppressWarnings("PHPMD.TooManyPublicMethods")
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects") — one file covering the
 * domain's value objects, so it names all of them by design.
 */
final class DomainValuesTest extends TestCase
{
    #[DataProvider('supportedExtensions')]
    public function testItRecognisesEverySupportedImageExtension(string $extension, ImageFormat $expected): void
    {
        self::assertSame($expected, ImageFormat::fromExtension($extension));
    }

    /** @return iterable<string, array{string, ImageFormat}> */
    public static function supportedExtensions(): iterable
    {
        yield 'png' => ['.png', ImageFormat::Png];
        yield 'jpg' => ['.jpg', ImageFormat::Jpg];
        yield 'jpeg' => ['.jpeg', ImageFormat::Jpeg];
        yield 'upper-case png' => ['.PNG', ImageFormat::Png];
        yield 'mixed-case jpeg' => ['.JpEg', ImageFormat::Jpeg];
    }

    #[DataProvider('unsupportedExtensions')]
    public function testItRejectsAnythingElse(string $extension): void
    {
        self::assertNull(ImageFormat::fromExtension($extension));
    }

    /** @return iterable<string, array{string}> */
    public static function unsupportedExtensions(): iterable
    {
        yield 'text' => ['.txt'];
        yield 'dicom' => ['.dcm'];
        yield 'no dot' => ['png'];
        yield 'empty' => [''];
    }

    public function testTheSupportedExtensionListIsThePublishedOne(): void
    {
        self::assertSame(['.png', '.jpg', '.jpeg'], ImageFormat::extensions());
    }

    public function testAnAbsentClinicalContextIsNull(): void
    {
        self::assertNull(ClinicalContext::fromNullable(null));
        self::assertNull(ClinicalContext::fromNullable(''));
    }

    public function testAShortClinicalContextIsUntouched(): void
    {
        $context = ClinicalContext::fromNullable('history of hypertension');

        self::assertInstanceOf(ClinicalContext::class, $context);
        self::assertSame('history of hypertension', $context->truncated());
    }

    public function testALongClinicalContextIsCutAtTheLimit(): void
    {
        $context = ClinicalContext::fromNullable(str_repeat('X', 5000));

        self::assertInstanceOf(ClinicalContext::class, $context);
        self::assertSame(ClinicalContext::MAX_LENGTH, strlen($context->truncated()));
    }

    public function testTruncationCountsCharactersNotBytes(): void
    {
        // A multi-byte note must not be cut mid-character; `mb_substr` is what
        // makes this port agree with the Python one on the same input.
        $context = ClinicalContext::fromNullable(str_repeat('é', 3000));

        self::assertInstanceOf(ClinicalContext::class, $context);
        self::assertSame(ClinicalContext::MAX_LENGTH, mb_strlen($context->truncated()));
    }

    public function testASeriesExplodesIntoOneImageReferencePerFile(): void
    {
        $series = new Series('series_1', ['/in/a.png', '/in/b.png']);
        $refs = $series->imageRefs();

        self::assertCount(2, $refs);
        self::assertSame('/in/a.png', $refs[0]->imagePath);
        self::assertSame('series_1', $refs[1]->seriesId);
    }

    public function testAnAnalysedImageCarriesWhatTheParserFound(): void
    {
        $analysis = \AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\ImageAnalysis::analysed(
            new ImageRef('/in/a.png', 'series_1'),
            FrozenClock::FIXED_NOW,
            new ExtractedFindings('RAW', 'CT', ['one', 'two'], 'plain english'),
        );

        self::assertTrue($analysis->isSuccess());
        self::assertSame(AnalysisStatus::Success, $analysis->status);
        self::assertSame('CT', $analysis->modality);
        self::assertSame(['one', 'two'], $analysis->findings);
        self::assertSame('plain english', $analysis->summary);
        self::assertSame('RAW', $analysis->rawResponse);
        self::assertNull($analysis->errorMessage);
    }

    public function testAFailedImageCarriesOnlyTheReason(): void
    {
        $analysis = \AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\ImageAnalysis::failed(
            new ImageRef('/in/a.png', 'series_1'),
            FrozenClock::FIXED_NOW,
            'disk on fire',
        );

        self::assertFalse($analysis->isSuccess());
        self::assertSame('disk on fire', $analysis->errorMessage);
        self::assertNull($analysis->rawResponse);
        self::assertNull($analysis->modality);
    }

    public function testASingleSeriesEvolutionExplainsWhyThereIsNoTrend(): void
    {
        $evolution = TemporalAnalysis::singleSeries(Builders::summary('series_1'), FrozenClock::FIXED_NOW);

        self::assertSame(ProgressionStatus::SingleSeries, $evolution->progression);
        self::assertSame(
            'Only one series available — temporal analysis requires multiple sessions.',
            $evolution->forecastedEvolution,
        );
        self::assertSame(['series_1'], $evolution->seriesIds);
        self::assertSame([], $evolution->treatmentRecommendations);
    }

    public function testThePipelineStateCountsSuccessesAndFailures(): void
    {
        $state = (new PipelineState('/in', '/out'))->withImageResults([
            Builders::analysis('/in/a.png', 's'),
            Builders::analysis('/in/b.png', 's', AnalysisStatus::Error),
            Builders::analysis('/in/c.png', 's'),
        ]);

        self::assertSame(2, $state->successCount());
        self::assertSame(1, $state->failureCount());
    }

    public function testEveryPipelineStateUpdateReturnsANewInstance(): void
    {
        $original = new PipelineState('/in', '/out');
        $updated = $original
            ->withImageResults([Builders::analysis('/in/a.png', 's')])
            ->withSeriesResults([Builders::summary('s')])
            ->withEvolutionResult(Builders::temporal())
            ->withReportPaths(['/out/x.json']);

        self::assertSame([], $original->imageResults);
        self::assertNull($original->evolutionResult);
        self::assertCount(1, $updated->imageResults);
        self::assertCount(1, $updated->seriesResults);
        self::assertInstanceOf(TemporalAnalysis::class, $updated->evolutionResult);
        self::assertSame(['/out/x.json'], $updated->reportPaths);
        // The immutable fields ride along untouched.
        self::assertSame('/in', $updated->inputDir);
        self::assertSame('/out', $updated->outputDir);
    }

    public function testTheMissingKeyErrorCarriesTheGuidanceMessage(): void
    {
        $error = new MissingApiKeyException();

        self::assertInstanceOf(MedicalImagingError::class, $error);
        self::assertSame(
            'GOOGLE_API_KEY is required. Set it in your environment or .env file.',
            $error->getMessage(),
        );
    }

    public function testTheFileScanErrorCarriesItsMessage(): void
    {
        $error = new FileScanException('Input directory not found or not readable: /nope');

        self::assertInstanceOf(MedicalImagingError::class, $error);
        self::assertStringContainsString('/nope', $error->getMessage());
    }

    public function testTheImageAnalysisErrorKeepsThePathAndTheCause(): void
    {
        $cause = new RuntimeException('sharp exploded');
        $error = new ImageAnalysisException('/in/a.png', $cause);

        self::assertSame('/in/a.png', $error->imagePath);
        self::assertSame('Failed to analyze image: /in/a.png — sharp exploded', $error->getMessage());
        self::assertSame($cause, $error->getPrevious());
    }
}
