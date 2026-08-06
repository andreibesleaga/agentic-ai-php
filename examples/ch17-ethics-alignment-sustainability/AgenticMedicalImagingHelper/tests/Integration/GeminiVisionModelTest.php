<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\Integration;

use AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\Gemini\GeminiVisionModel;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\Gemini\ImagePart;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\Gemini\OfflineVisionModel;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\Gemini\SafeVisionModel;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\Gemini\VisionModelFactory;
use Gemini\Data\Blob;
use Gemini\Enums\MimeType;
use Gemini\Resources\GenerativeModel;
use Gemini\Responses\GenerativeModel\GenerateContentResponse;
use Gemini\Testing\ClientFake;
use PHPUnit\Framework\TestCase;

/**
 * The live transport, driven against the Gemini client's own `ClientFake`.
 *
 * This is the closest the offline suite gets to the wire: the request is built
 * by the real adapter and asserted on the fake, so the `Blob`, the model id and
 * the Google Search tool are all checked without a socket.
 *
 * @SuppressWarnings("PHPMD.TooManyPublicMethods") — the transport and the
 * factory that chooses it, one behaviour per test.
 */
final class GeminiVisionModelTest extends TestCase
{
    private function fake(string $text = 'model output'): ClientFake
    {
        return new ClientFake([
            GenerateContentResponse::fake([
                'candidates' => [['content' => ['parts' => [['text' => $text]]]]],
            ]),
        ]);
    }

    public function testItReturnsTheModelsText(): void
    {
        $model = new GeminiVisionModel($this->fake('the analysis'));

        self::assertSame('the analysis', $model->generate('a prompt'));
    }

    public function testItReportsItselfAsLive(): void
    {
        self::assertTrue((new GeminiVisionModel($this->fake()))->isLive());
    }

    public function testItUsesThePublishedDefaultModel(): void
    {
        self::assertSame('gemini-2.5-pro', GeminiVisionModel::DEFAULT_MODEL);

        $fake = $this->fake();
        (new GeminiVisionModel($fake))->generate('a prompt');

        $fake->assertSent(resource: GenerativeModel::class, model: 'gemini-2.5-pro', callback: 1);
    }

    public function testItHonoursAModelOverride(): void
    {
        $fake = $this->fake();
        (new GeminiVisionModel($fake, 'gemini-2.5-flash'))->generate('a prompt');

        $fake->assertSent(resource: GenerativeModel::class, model: 'gemini-2.5-flash', callback: 1);
    }

    public function testATextOnlyCallSendsExactlyThePrompt(): void
    {
        $fake = $this->fake();
        (new GeminiVisionModel($fake))->generate('the series prompt');

        $fake->assertSent(
            resource: GenerativeModel::class,
            model: 'gemini-2.5-pro',
            callback: static fn (string $method, array $parameters): bool =>
                $method === 'generateContent'
                && $parameters === ['the series prompt'],
        );
    }

    public function testAnImageCallSendsTheBlobBeforeThePrompt(): void
    {
        $fake = $this->fake();
        (new GeminiVisionModel($fake))->generate('the image prompt', new ImagePart('PNGBYTES'));

        $fake->assertSent(
            resource: GenerativeModel::class,
            model: 'gemini-2.5-pro',
            callback: static function (string $method, array $parameters): bool {
                if ($method !== 'generateContent' || count($parameters) !== 2) {
                    return false;
                }
                [$blob, $prompt] = $parameters;

                return $blob instanceof Blob
                    && $blob->mimeType === MimeType::IMAGE_PNG
                    && $blob->data === base64_encode('PNGBYTES')
                    && $prompt === 'the image prompt';
            },
        );
    }

    public function testItEnablesGoogleSearchGroundingOnEveryCall(): void
    {
        $fake = $this->fake();
        (new GeminiVisionModel($fake))->generate('a prompt');

        $fake->assertFunctionCalled(
            resource: GenerativeModel::class,
            model: 'gemini-2.5-pro',
            callback: static fn (string $method, array $parameters): bool =>
                $method === 'withTool'
                && ($parameters[0]->googleSearch ?? null) !== null,
        );
    }

    // ── the factory ──────────────────────────────────────────────────────

    public function testNoKeySelectsTheOfflineModel(): void
    {
        $model = (new VisionModelFactory([]))->make();

        self::assertInstanceOf(OfflineVisionModel::class, $model);
        self::assertFalse($model->isLive());
    }

    public function testAnEmptyKeySelectsTheOfflineModel(): void
    {
        $model = (new VisionModelFactory(['GOOGLE_API_KEY' => '']))->make();

        self::assertInstanceOf(OfflineVisionModel::class, $model);
        self::assertFalse((new VisionModelFactory(['GOOGLE_API_KEY' => '']))->hasKey());
    }

    public function testEitherKeyVariableFlipsItLive(): void
    {
        foreach (VisionModelFactory::KEY_VARS as $name) {
            $factory = new VisionModelFactory([$name => 'k']);

            self::assertTrue($factory->hasKey(), $name);
            self::assertInstanceOf(SafeVisionModel::class, $factory->make($this->fake()));
        }
    }

    public function testTheLiveModelIsAlwaysWrappedInTheFallbackArm(): void
    {
        $model = (new VisionModelFactory(['GOOGLE_API_KEY' => 'k']))->make($this->fake('live text'));

        self::assertTrue($model->isLive());
        self::assertSame('live text', $model->generate('a prompt'));
    }

    public function testTheModelNameFallsBackToTheDefault(): void
    {
        self::assertSame('gemini-2.5-pro', (new VisionModelFactory([]))->model());
        self::assertSame(
            'gemini-2.0-flash',
            (new VisionModelFactory(['GEMINI_MODEL' => 'gemini-2.0-flash']))->model(),
        );
    }

    public function testGoogleApiKeyWinsWhenBothAreSet(): void
    {
        $factory = new VisionModelFactory(['GOOGLE_API_KEY' => 'first', 'GEMINI_API_KEY' => 'second']);

        self::assertTrue($factory->hasKey());
        self::assertSame(['GOOGLE_API_KEY', 'GEMINI_API_KEY'], VisionModelFactory::KEY_VARS);
    }
}
