<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch01\EcoPharmaRedesigner\Integration;

use AgenticAi\Ch01\EcoPharmaRedesigner\Gemini\CannedModel;
use AgenticAi\Ch01\EcoPharmaRedesigner\Gemini\GeminiModel;
use AgenticAi\Ch01\EcoPharmaRedesigner\Gemini\GenerateRequest;
use AgenticAi\Ch01\EcoPharmaRedesigner\Gemini\SafeModel;
use AgenticAi\Ch01\EcoPharmaRedesigner\Schema;
use AgenticAi\Tests\Ch01\EcoPharmaRedesigner\Fixtures;
use Gemini\Exceptions\ErrorException;
use Gemini\Factory;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../Fixtures.php';

/**
 * The same adapter, but through the client library's *real* transporter over a
 * Guzzle `MockHandler`: this is what pins the bytes on the wire — the endpoint,
 * the header the key rides in, and the inline base64 image part — and what the
 * library does with a response it cannot hydrate.
 *
 * That last case is the one worth reading. `google-gemini-php/client` maps
 * `finishReason` onto a closed backed enum, so a value Google ships after the
 * library's last release comes back as a `ValueError`, i.e. an `\Error` rather
 * than an `\Exception`. Arm 3 of the seam catches `\Throwable` precisely so that
 * a new Google enum value degrades to the fixture instead of killing the run.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) a test that wires up the example's whole
 * object graph exceeds a *production* coupling budget by construction; the
 * limit is enforced without exception on src/ and bin/.
 */
final class GeminiTransportTest extends TestCase
{
    /** @var list<array{request: Request}> */
    private array $sent = [];

    public function testItPostsToGenerateContentForTheConfiguredModel(): void
    {
        $model = $this->modelReturning($this->candidate('{}'));
        $model->generate(new GenerateRequest(Schema::Esg, 'prompt'));

        $request = $this->sent[0]['request'];

        self::assertSame('POST', $request->getMethod());
        self::assertSame(
            'https://generativelanguage.googleapis.com/v1beta/models/'
                . GeminiModel::DEFAULT_MODEL . ':generateContent',
            (string) $request->getUri(),
        );
    }

    public function testItSendsTheKeyAsAHeaderNotAQueryParameter(): void
    {
        $model = $this->modelReturning($this->candidate('{}'));
        $model->generate(new GenerateRequest(Schema::Esg, 'prompt'));

        $request = $this->sent[0]['request'];

        self::assertSame('AIza-test', $request->getHeaderLine('x-goog-api-key'));
        self::assertStringNotContainsString('AIza-test', (string) $request->getUri());
    }

    public function testTheImageRidesAsAnInlineBase64PartAlongsideThePrompt(): void
    {
        $model = $this->modelReturning($this->candidate('{}'));
        $model->generate(new GenerateRequest(Schema::Vision, 'look at this', 'RAWPNGBYTES'));

        $parts = $this->body()['contents'][0]['parts'];

        self::assertSame('look at this', $parts[0]['text']);
        self::assertSame('image/png', $parts[1]['inlineData']['mimeType']);
        self::assertSame('RAWPNGBYTES', base64_decode($parts[1]['inlineData']['data'], true));
    }

    public function testTheResponseSchemaTravelsInTheGenerationConfig(): void
    {
        $model = $this->modelReturning($this->candidate('{}'));
        $model->generate(new GenerateRequest(Schema::Esg, 'prompt'));

        $config = $this->body()['generationConfig'];

        self::assertSame('application/json', $config['responseMimeType']);
        self::assertSame(Schema::Esg->responseSchema()->toArray(), $config['responseSchema']);
    }

    public function testAnUnknownFinishReasonRaisesAnErrorNotAnException(): void
    {
        $model = $this->modelReturning($this->candidate('{}', 'FINISH_REASON_FROM_THE_FUTURE'));

        try {
            $model->generate(new GenerateRequest(Schema::Esg, 'prompt'));
            self::fail('Expected the client library to reject the unknown finishReason.');
        } catch (\Throwable $thrown) {
            self::assertInstanceOf(\Error::class, $thrown);
            self::assertNotInstanceOf(\Exception::class, $thrown);
        }
    }

    public function testThatErrorStillDegradesToTheCannedFixture(): void
    {
        $canned = new CannedModel((new Fixtures())->analysis());
        $safe = new SafeModel(
            $this->modelReturning($this->candidate('{}', 'FINISH_REASON_FROM_THE_FUTURE')),
            $canned,
        );

        $request = new GenerateRequest(Schema::Esg, 'prompt');

        self::assertSame($canned->generate($request), $safe->generate($request));
    }

    public function testAnApiErrorResponseSurfacesAsTheLibrarysErrorException(): void
    {
        $body = json_encode([
            'error' => ['code' => 429, 'message' => 'Quota exceeded', 'status' => 'RESOURCE_EXHAUSTED'],
        ], JSON_THROW_ON_ERROR);
        $model = $this->modelReturning(new Response(429, ['content-type' => 'application/json'], $body));

        $this->expectException(ErrorException::class);
        $model->generate(new GenerateRequest(Schema::Esg, 'prompt'));
    }

    /** @return array<string, mixed> */
    private function body(): array
    {
        $decoded = json_decode((string) $this->sent[0]['request']->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);

        return $decoded;
    }

    private function candidate(string $text, string $finishReason = 'STOP'): Response
    {
        $body = json_encode([
            'candidates' => [[
                'content' => ['parts' => [['text' => $text]], 'role' => 'model'],
                'finishReason' => $finishReason,
            ]],
            'usageMetadata' => ['promptTokenCount' => 1, 'totalTokenCount' => 2],
        ], JSON_THROW_ON_ERROR);

        return new Response(200, ['content-type' => 'application/json'], $body);
    }

    /**
     * @SuppressWarnings(PHPMD.StaticAccess) Guzzle exposes its handler stack and
     * middleware only as static factories; there is no instance alternative.
     */
    private function modelReturning(Response $response): GeminiModel
    {
        $stack = HandlerStack::create(new MockHandler([$response]));
        $stack->push(Middleware::history($this->sent));

        $client = (new Factory())
            ->withApiKey('AIza-test')
            ->withHttpClient(new Client(['handler' => $stack]))
            ->make();

        return new GeminiModel($client);
    }
}
