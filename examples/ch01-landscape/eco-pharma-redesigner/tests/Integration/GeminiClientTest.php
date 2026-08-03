<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch01\EcoPharmaRedesigner\Integration;

use AgenticAi\Ch01\EcoPharmaRedesigner\Exception\MalformedResponseException;
use AgenticAi\Ch01\EcoPharmaRedesigner\Gemini\GeminiClient;
use AgenticAi\Ch01\EcoPharmaRedesigner\Gemini\GenerateRequest;
use AgenticAi\Ch01\EcoPharmaRedesigner\Schema;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

/**
 * The vendored client against a Guzzle `MockHandler` — a real adapter driven by
 * canned HTTP, so the multimodal request shape is asserted without a network.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) a test that wires up the example's whole
 * object graph exceeds a *production* coupling budget by construction; the
 * limit is enforced without exception on src/ and bin/.
 */
final class GeminiClientTest extends TestCase
{
    /** @var list<array{request: Request}> */
    private array $sent = [];

    public function testItPostsToGenerateContentForTheConfiguredModel(): void
    {
        $client = $this->clientReturning($this->candidate('{"currentMaterials":[],"chemicalConstraints":[]}'));
        $client->generate(new GenerateRequest(Schema::Vision, 'prompt'));

        $request = $this->sent[0]['request'];

        self::assertSame('POST', $request->getMethod());
        self::assertSame(
            GeminiClient::BASE_URL . GeminiClient::DEFAULT_MODEL . ':generateContent',
            (string) $request->getUri(),
        );
    }

    public function testItSendsTheKeyAsAHeaderNotAQueryParameter(): void
    {
        $client = $this->clientReturning($this->candidate('{}'));
        $client->generate(new GenerateRequest(Schema::Esg, 'prompt'));

        $request = $this->sent[0]['request'];

        self::assertSame('AIza-test', $request->getHeaderLine('x-goog-api-key'));
        self::assertStringNotContainsString('AIza-test', (string) $request->getUri());
    }

    public function testItSendsTheImageAsAnInlineBase64Part(): void
    {
        $client = $this->clientReturning($this->candidate('{}'));
        $client->generate(new GenerateRequest(Schema::Vision, 'look at this', 'RAWPNGBYTES'));

        $body = $this->body();
        $parts = $body['contents'][0]['parts'];

        self::assertSame('look at this', $parts[0]['text']);
        self::assertSame('image/png', $parts[1]['inlineData']['mimeType']);
        self::assertSame('RAWPNGBYTES', base64_decode($parts[1]['inlineData']['data'], true));
    }

    public function testItOmitsTheImagePartForTextOnlyAgents(): void
    {
        $client = $this->clientReturning($this->candidate('{}'));
        $client->generate(new GenerateRequest(Schema::Esg, 'text only'));

        self::assertCount(1, $this->body()['contents'][0]['parts']);
    }

    public function testItConstrainsGenerationWithTheJsonResponseSchema(): void
    {
        $client = $this->clientReturning($this->candidate('{}'));
        $client->generate(new GenerateRequest(Schema::Esg, 'prompt'));

        $config = $this->body()['generationConfig'];

        self::assertSame('application/json', $config['responseMimeType']);
        self::assertSame(Schema::Esg->responseSchema(), $config['responseSchema']);
    }

    public function testItDecodesTheCandidateJsonIntoAnArray(): void
    {
        $client = $this->clientReturning($this->candidate('{"currentMaterials":["PVC"],"chemicalConstraints":[]}'));

        $result = $client->generate(new GenerateRequest(Schema::Vision, 'prompt'));

        self::assertSame(['currentMaterials' => ['PVC'], 'chemicalConstraints' => []], $result);
    }

    public function testItConcatenatesMultipleTextParts(): void
    {
        $body = json_encode([
            'candidates' => [['content' => ['parts' => [['text' => '{"a":'], ['text' => '1}']]]]],
        ], JSON_THROW_ON_ERROR);
        $client = $this->clientReturning(new Response(200, [], $body));

        self::assertSame(['a' => 1], $client->generate(new GenerateRequest(Schema::Esg, 'p')));
    }

    public function testItRejectsAResponseWithNoCandidates(): void
    {
        $client = $this->clientReturning(new Response(200, [], '{"candidates":[]}'));

        $this->expectException(MalformedResponseException::class);
        $client->generate(new GenerateRequest(Schema::Esg, 'p'));
    }

    public function testItRejectsACandidateWhoseTextIsNotJson(): void
    {
        $client = $this->clientReturning($this->candidate('I am afraid I cannot do that'));

        $this->expectException(MalformedResponseException::class);
        $client->generate(new GenerateRequest(Schema::Esg, 'p'));
    }

    public function testItRejectsACandidateThatDecodesToAScalar(): void
    {
        $client = $this->clientReturning($this->candidate('"just a string"'));

        $this->expectException(MalformedResponseException::class);
        $this->expectExceptionMessageMatches('/not an object/');
        $client->generate(new GenerateRequest(Schema::Esg, 'p'));
    }

    public function testItReportsItselfAsLive(): void
    {
        self::assertTrue($this->clientReturning($this->candidate('{}'))->isLive());
    }

    /** @return array<string, mixed> */
    private function body(): array
    {
        $decoded = json_decode((string) $this->sent[0]['request']->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);

        return $decoded;
    }

    private function candidate(string $text): Response
    {
        $body = json_encode([
            'candidates' => [['content' => ['parts' => [['text' => $text]], 'role' => 'model']]],
        ], JSON_THROW_ON_ERROR);

        return new Response(200, [], $body);
    }

    /**
     * @SuppressWarnings(PHPMD.StaticAccess) Guzzle exposes its handler stack and
     * middleware only as static factories; there is no instance alternative.
     */
    private function clientReturning(Response $response): GeminiClient
    {
        $stack = HandlerStack::create(new MockHandler([$response]));
        $stack->push(Middleware::history($this->sent));

        return new GeminiClient(new Client(['handler' => $stack]), 'AIza-test');
    }
}
