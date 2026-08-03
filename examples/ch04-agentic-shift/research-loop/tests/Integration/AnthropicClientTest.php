<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch04\ResearchLoop\Integration;

use AgenticAi\Ch04\ResearchLoop\Anthropic\AnthropicClient;
use AgenticAi\Ch04\ResearchLoop\Anthropic\MessageRequest;
use AgenticAi\Ch04\ResearchLoop\Exception\MalformedResponseException;
use AgenticAi\Ch04\ResearchLoop\WebSearchTool;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

/**
 * The vendored client against a Guzzle `MockHandler` — a real adapter driven by
 * canned HTTP, so the request shape is asserted without touching the network.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) a test that wires up the example's whole
 * object graph exceeds a *production* coupling budget by construction; the
 * limit is enforced without exception on src/ and bin/.
 */
final class AnthropicClientTest extends TestCase
{
    /** @var list<array{request: Request}> */
    private array $sent = [];

    public function testItPostsToTheMessagesEndpointWithTheAuthHeaders(): void
    {
        $client = $this->clientReturning(new Response(200, [], $this->textBody('hi')));
        $client->create(new MessageRequest('claude-sonnet-4-6', 1024, [['role' => 'user', 'content' => 'hi']]));

        $request = $this->sent[0]['request'];

        self::assertSame('POST', $request->getMethod());
        self::assertSame(AnthropicClient::MESSAGES_URL, (string) $request->getUri());
        self::assertSame('sk-test', $request->getHeaderLine('x-api-key'));
        self::assertSame(AnthropicClient::API_VERSION, $request->getHeaderLine('anthropic-version'));
    }

    public function testItSendsTheModelTokenBudgetAndToolsOnTheWire(): void
    {
        $client = $this->clientReturning(new Response(200, [], $this->textBody('hi')));
        $client->create(new MessageRequest(
            'claude-sonnet-4-6',
            1024,
            [['role' => 'user', 'content' => 'hi']],
            [(new WebSearchTool())->definition()],
        ));

        $body = json_decode((string) $this->sent[0]['request']->getBody(), true, 512, JSON_THROW_ON_ERROR);

        self::assertIsArray($body);
        self::assertSame('claude-sonnet-4-6', $body['model']);
        self::assertSame(1024, $body['max_tokens']);
        self::assertSame('web_search', $body['tools'][0]['name']);
        self::assertSame('object', $body['tools'][0]['input_schema']['type']);
    }

    public function testItOmitsToolsEntirelyOnTheCeilingTurn(): void
    {
        $client = $this->clientReturning(new Response(200, [], $this->textBody('hi')));
        $client->create(new MessageRequest('claude-sonnet-4-6', 1024, [['role' => 'user', 'content' => 'hi']]));

        $body = json_decode((string) $this->sent[0]['request']->getBody(), true, 512, JSON_THROW_ON_ERROR);

        self::assertIsArray($body);
        self::assertArrayNotHasKey('tools', $body);
    }

    public function testItParsesATextAnswer(): void
    {
        $client = $this->clientReturning(new Response(200, [], $this->textBody('The answer is 42.')));

        $response = $client->create(new MessageRequest('m', 1, []));

        self::assertSame('The answer is 42.', $response->content->text());
        self::assertFalse($response->isToolUse());
    }

    public function testItParsesAToolUseTurn(): void
    {
        $body = json_encode([
            'stop_reason' => 'tool_use',
            'content' => [
                ['type' => 'tool_use', 'id' => 'tu_9', 'name' => 'web_search', 'input' => ['query' => 'ReAct']],
            ],
        ], JSON_THROW_ON_ERROR);
        $client = $this->clientReturning(new Response(200, [], $body));

        $response = $client->create(new MessageRequest('m', 1, []));
        $uses = $response->content->toolUses();

        self::assertTrue($response->isToolUse());
        self::assertSame('tu_9', $uses[0]->id);
        self::assertSame(['query' => 'ReAct'], $uses[0]->input);
    }

    public function testItRejectsANonJsonBody(): void
    {
        $client = $this->clientReturning(new Response(200, [], '<html>gateway error</html>'));

        $this->expectException(MalformedResponseException::class);
        $client->create(new MessageRequest('m', 1, []));
    }

    public function testItRejectsAPayloadWithoutContent(): void
    {
        $client = $this->clientReturning(new Response(200, [], '{"stop_reason":"end_turn"}'));

        $this->expectException(MalformedResponseException::class);
        $client->create(new MessageRequest('m', 1, []));
    }

    public function testItRejectsAToolUseStopReasonWithNoToolUseBlock(): void
    {
        $body = json_encode([
            'stop_reason' => 'tool_use',
            'content' => [['type' => 'text', 'text' => 'I would like to search']],
        ], JSON_THROW_ON_ERROR);
        $client = $this->clientReturning(new Response(200, [], $body));

        $this->expectException(MalformedResponseException::class);
        $this->expectExceptionMessageMatches('/without a tool_use block/');
        $client->create(new MessageRequest('m', 1, []));
    }

    public function testItReportsItselfAsLive(): void
    {
        self::assertTrue($this->clientReturning(new Response(200, [], $this->textBody('x')))->isLive());
    }

    /**
     * @SuppressWarnings(PHPMD.StaticAccess) Guzzle exposes its handler stack and
     * middleware only as static factories; there is no instance alternative.
     */
    private function clientReturning(Response $response): AnthropicClient
    {
        $stack = HandlerStack::create(new MockHandler([$response]));
        $stack->push(Middleware::history($this->sent));

        return new AnthropicClient(new Client(['handler' => $stack]), 'sk-test');
    }

    private function textBody(string $text): string
    {
        return json_encode([
            'stop_reason' => 'end_turn',
            'content' => [['type' => 'text', 'text' => $text]],
        ], JSON_THROW_ON_ERROR);
    }
}
