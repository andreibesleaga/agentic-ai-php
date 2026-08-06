<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch01\EcoPharmaRedesigner\Integration;

use AgenticAi\Ch01\EcoPharmaRedesigner\Exception\MalformedResponseException;
use AgenticAi\Ch01\EcoPharmaRedesigner\Gemini\GeminiModel;
use AgenticAi\Ch01\EcoPharmaRedesigner\Gemini\GenerateRequest;
use AgenticAi\Ch01\EcoPharmaRedesigner\Schema;
use Gemini\Data\Blob;
use Gemini\Data\GenerationConfig;
use Gemini\Data\UsageMetadata;
use Gemini\Enums\MimeType;
use Gemini\Enums\ResponseMimeType;
use Gemini\Exceptions\ErrorException;
use Gemini\Resources\GenerativeModel;
use Gemini\Responses\GenerativeModel\GenerateContentResponse;
use Gemini\Testing\ClientFake;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The adapter over `google-gemini-php/client`, driven by the library's own
 * `Gemini\Testing\ClientFake` — the same seam ch05 uses for
 * `openai-php/client`. No bespoke double, no socket: the fake records exactly
 * what the adapter asked the library for, so what is asserted here is the call
 * the real client would have made.
 *
 * The wire bytes those calls turn into are asserted separately, in
 * {@see GeminiTransportTest}, against a real transporter.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) a test that wires up the example's whole
 * object graph exceeds a *production* coupling budget by construction; the
 * limit is enforced without exception on src/ and bin/.
 */
final class GeminiModelTest extends TestCase
{
    public function testItAsksTheConfiguredModelForContent(): void
    {
        $fake = $this->fakeReturning('{"currentMaterials":[],"chemicalConstraints":[]}');
        $this->modelFor($fake)->generate(new GenerateRequest(Schema::Vision, 'prompt'));

        $fake->assertSent(GenerativeModel::class, GeminiModel::DEFAULT_MODEL, 1);
    }

    public function testItSendsTheImageAsAnInlineBase64Part(): void
    {
        $fake = $this->fakeReturning('{}');
        $this->modelFor($fake)->generate(new GenerateRequest(Schema::Vision, 'look at this', 'RAWPNGBYTES'));

        $parts = $this->partsSent($fake);

        self::assertSame('look at this', $parts[0]);
        self::assertInstanceOf(Blob::class, $parts[1]);
        self::assertSame(MimeType::IMAGE_PNG, $parts[1]->mimeType);
        self::assertSame('RAWPNGBYTES', base64_decode($parts[1]->data, true));
    }

    public function testItOmitsTheImagePartForTextOnlyAgents(): void
    {
        $fake = $this->fakeReturning('{}');
        $this->modelFor($fake)->generate(new GenerateRequest(Schema::Esg, 'text only'));

        self::assertSame(['text only'], $this->partsSent($fake));
    }

    public function testItConstrainsGenerationWithTheJsonResponseSchema(): void
    {
        $fake = $this->fakeReturning('{}');
        $this->modelFor($fake)->generate(new GenerateRequest(Schema::Esg, 'prompt'));

        $config = $this->configSent($fake);

        self::assertSame(ResponseMimeType::APPLICATION_JSON, $config->responseMimeType);
        self::assertSame(
            Schema::Esg->responseSchema()->toArray(),
            $config->responseSchema?->toArray(),
        );
    }

    public function testItDecodesTheCandidateJsonIntoAnArray(): void
    {
        $fake = $this->fakeReturning('{"currentMaterials":["PVC"],"chemicalConstraints":[]}');

        $result = $this->modelFor($fake)->generate(new GenerateRequest(Schema::Vision, 'prompt'));

        self::assertSame(['currentMaterials' => ['PVC'], 'chemicalConstraints' => []], $result);
    }

    public function testItConcatenatesMultipleTextParts(): void
    {
        $fake = new ClientFake([$this->candidate('{"a":', '1}')]);

        self::assertSame(['a' => 1], $this->modelFor($fake)->generate(new GenerateRequest(Schema::Esg, 'p')));
    }

    public function testItRejectsAResponseWithNoCandidates(): void
    {
        $fake = new ClientFake([new GenerateContentResponse(
            candidates: [],
            usageMetadata: new UsageMetadata(promptTokenCount: 1, totalTokenCount: 1),
        )]);

        $this->expectException(MalformedResponseException::class);
        $this->expectExceptionMessageMatches('/no candidate content/');
        $this->modelFor($fake)->generate(new GenerateRequest(Schema::Esg, 'p'));
    }

    /** The model answered, but not with the JSON object the schema asked for. */
    #[DataProvider('provideMalformedCandidates')]
    public function testItRejectsACandidateThatIsNotAJsonObject(string $text, string $pattern): void
    {
        $fake = $this->fakeReturning($text);

        $this->expectException(MalformedResponseException::class);
        $this->expectExceptionMessageMatches($pattern);
        $this->modelFor($fake)->generate(new GenerateRequest(Schema::Esg, 'p'));
    }

    public function testAProviderErrorPropagatesSoTheSeamCanFallBack(): void
    {
        // ClientFake throws any Throwable queued as a response, so this is the
        // library's own exception reaching SafeModel's fallback arm.
        $fake = new ClientFake([
            new ErrorException(['code' => 429, 'message' => 'quota', 'status' => 'RESOURCE_EXHAUSTED']),
        ]);

        $this->expectException(ErrorException::class);
        $this->modelFor($fake)->generate(new GenerateRequest(Schema::Esg, 'p'));
    }

    public function testItReportsItselfAsLive(): void
    {
        self::assertTrue($this->modelFor(new ClientFake())->isLive());
    }

    /** @return iterable<string, array{string, string}> */
    public static function provideMalformedCandidates(): iterable
    {
        yield 'prose instead of JSON' => ['I am afraid I cannot do that', '/was not JSON/'];
        yield 'a JSON scalar' => ['"just a string"', '/not an object/'];
        yield 'an empty text part' => ['', '/no text part/'];
    }

    private function modelFor(ClientFake $fake): GeminiModel
    {
        return new GeminiModel($fake);
    }

    private function fakeReturning(string $text): ClientFake
    {
        return new ClientFake([$this->candidate($text)]);
    }

    /** A hydrated response whose single candidate carries the given text parts. */
    private function candidate(string ...$texts): GenerateContentResponse
    {
        return GenerateContentResponse::fake([
            'candidates' => [
                [
                    'content' => [
                        'parts' => array_map(static fn (string $text): array => ['text' => $text], $texts),
                    ],
                ],
            ],
        ]);
    }

    /**
     * Read back the parts the adapter handed to `generateContent()`. `ClientFake`
     * exposes recorded calls only through the assertion callback, so the capture
     * happens inside one.
     *
     * @return list<mixed>
     */
    private function partsSent(ClientFake $fake): array
    {
        $captured = [];
        $fake->assertSent(GenerativeModel::class, callback: static function (string $method, array $args) use (&$captured): bool {
            if ($method === 'generateContent' && is_array($args[0] ?? null)) {
                $captured = array_values($args[0]);
            }

            return true;
        });

        return $captured;
    }

    /** The `GenerationConfig` the adapter configured, read back the same way. */
    private function configSent(ClientFake $fake): GenerationConfig
    {
        $captured = null;
        $fake->assertFunctionCalled(GenerativeModel::class, callback: static function (string $method, array $args) use (&$captured): bool {
            if ($method === 'withGenerationConfig' && ($args[0] ?? null) instanceof GenerationConfig) {
                $captured = $args[0];
            }

            return true;
        });

        self::assertInstanceOf(GenerationConfig::class, $captured);

        return $captured;
    }
}
