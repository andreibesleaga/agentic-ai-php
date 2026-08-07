<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\Unit;

use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\Disclaimer;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\ProgressionStatus;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\Gemini\ImagePart;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\Gemini\OfflineVisionModel;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\Gemini\PromptLibrary;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\Gemini\ResponseParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The offline text is the most sensitive prose in this example: it is what a
 * reader sees first, and it is medical-looking output produced by no model at
 * all. These tests pin the properties that keep it honest.
 *
 * @SuppressWarnings("PHPMD.TooManyPublicMethods") — the offline text is the
 * most safety-sensitive prose here; each property is pinned separately.
 */
final class OfflineVisionModelTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function everyCannedResponse(): iterable
    {
        yield 'image' => [OfflineVisionModel::IMAGE_RESPONSE];
        yield 'series' => [OfflineVisionModel::SERIES_RESPONSE];
        yield 'evolution' => [OfflineVisionModel::EVOLUTION_RESPONSE];
    }

    #[DataProvider('everyCannedResponse')]
    public function testEveryCannedResponseCarriesTheDisclaimer(string $response): void
    {
        self::assertStringEndsWith(Disclaimer::TEXT, $response);
    }

    #[DataProvider('everyCannedResponse')]
    public function testEveryCannedResponseSaysNoModelWasCalled(string $response): void
    {
        self::assertMatchesRegularExpression('/no (vision )?model was called/i', $response);
    }

    public function testTheCannedImageResponseNamesNoModality(): void
    {
        self::assertStringContainsString('Modality: not determined offline', OfflineVisionModel::IMAGE_RESPONSE);
        self::assertNull((new ResponseParser())->modality(OfflineVisionModel::IMAGE_RESPONSE));
    }

    public function testTheCannedImageResponseSaysNothingWasReadFromTheImage(): void
    {
        self::assertStringContainsString(
            'nothing here was read from the image',
            OfflineVisionModel::IMAGE_RESPONSE,
        );
        self::assertStringContainsString(
            'Nothing in this report describes your image.',
            OfflineVisionModel::IMAGE_RESPONSE,
        );
    }

    public function testTheCannedImageResponseClaimsNoConfidence(): void
    {
        self::assertStringContainsString(
            'Confidence: none — a placeholder is not a measurement',
            OfflineVisionModel::IMAGE_RESPONSE,
        );
    }

    public function testTheCannedSeriesResponseOffersNoDiagnosis(): void
    {
        self::assertSame(
            'not assessed offline (no model was called)',
            (new ResponseParser())->diagnosis(OfflineVisionModel::SERIES_RESPONSE),
        );
    }

    public function testTheCannedEvolutionReportsAnInconclusiveProgression(): void
    {
        self::assertSame(
            ProgressionStatus::Inconclusive,
            (new ResponseParser())->progression(OfflineVisionModel::EVOLUTION_RESPONSE),
        );
    }

    #[DataProvider('everyCannedResponse')]
    public function testEveryCannedResponsePointsAtTheKeyVariables(string $response): void
    {
        self::assertStringContainsString('GOOGLE_API_KEY', $response);
        self::assertStringContainsString('GEMINI_API_KEY', $response);
    }

    public function testTheOfflineModelIsNotLive(): void
    {
        self::assertFalse((new OfflineVisionModel())->isLive());
    }

    public function testTheOfflineModelIsDeterministic(): void
    {
        $model = new OfflineVisionModel();
        $first = $model->generate('any prompt');
        $second = $model->generate('any prompt');

        self::assertSame($first, $second);
    }

    public function testTheOfflineModelRoutesOnTheKindOfCall(): void
    {
        $model = new OfflineVisionModel();

        self::assertSame(
            OfflineVisionModel::IMAGE_RESPONSE,
            $model->generate(PromptLibrary::IMAGE_ANALYSIS_PROMPT, new ImagePart('bytes')),
        );
        self::assertSame(
            OfflineVisionModel::EVOLUTION_RESPONSE,
            $model->generate(PromptLibrary::evolutionPrompt(2, 'summaries')),
        );
        self::assertSame(
            OfflineVisionModel::SERIES_RESPONSE,
            $model->generate(PromptLibrary::seriesPrompt('s', 1, 'analyses')),
        );
    }

    public function testAnImagePartWinsOverThePromptText(): void
    {
        // Belt and braces: even an evolution prompt with an image attached is an
        // image call, because that is the only call that ever carries one.
        $model = new OfflineVisionModel();

        self::assertSame(
            OfflineVisionModel::IMAGE_RESPONSE,
            $model->generate(PromptLibrary::evolutionPrompt(2, 'x'), new ImagePart('bytes')),
        );
    }
}
