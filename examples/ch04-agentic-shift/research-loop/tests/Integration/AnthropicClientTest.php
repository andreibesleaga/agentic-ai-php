<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch04\ResearchLoop\Integration;

use AgenticAi\Ch04\ResearchLoop\Anthropic\AnthropicClient;
use AgenticAi\Ch04\ResearchLoop\Anthropic\ClientFactory;
use AgenticAi\Ch04\ResearchLoop\Anthropic\MessageRequest;
use AgenticAi\Ch04\ResearchLoop\Anthropic\OfflineClient;
use AgenticAi\Ch04\ResearchLoop\Anthropic\SafeClient;
use AgenticAi\Ch04\ResearchLoop\Exception\MalformedResponseException;
use AgenticAi\Ch04\ResearchLoop\WebSearchTool;
use Anthropic\Core\Exceptions\APIException;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;

/**
 * The real adapter driven by canned HTTP.
 *
 * The official SDK does the sending, but it sends through a Guzzle
 * `MockHandler` injected via {@see ClientFactory} — the same class production
 * uses — so the URL, the headers and the JSON under assertion here are the ones
 * a live run would produce. Nothing leaves the process.
 *
 * Every queued response carries `content-type: application/json`. Without that
 * header the SDK's decoder takes its streaming path, hands back a `Generator`,
 * and `create()` fails on its declared return type — a trap far better met in a
 * fixture than in production.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) a test that wires up the example's whole
 * object graph exceeds a *production* coupling budget by construction; the
 * limit is enforced without exception on src/ and bin/.
 */
final class AnthropicClientTest extends TestCase
{
    /** @var list<RequestInterface> every request the SDK sent, in order */
    private array $sent = [];

    public function testItPostsToTheMessagesEndpointWithTheAuthHeaders(): void
    {
        $client = $this->clientReturning(self::textBody('hi'));
        $client->create(new MessageRequest('claude-sonnet-4-6', 1024, [['role' => 'user', 'content' => 'hi']]));

        $request = $this->sent[0];

        self::assertSame('POST', $request->getMethod());
        self::assertSame('https://api.anthropic.com/v1/messages', (string) $request->getUri());
        self::assertSame('sk-test', $request->getHeaderLine('x-api-key'));
        // The SDK owns the `anthropic-version` pin, which is one of the things
        // adopting it buys: that header cannot drift out of date here.
        self::assertNotSame('', $request->getHeaderLine('anthropic-version'));
    }

    public function testItSendsTheModelTokenBudgetAndToolsOnTheWire(): void
    {
        $client = $this->clientReturning(self::textBody('hi'));
        $client->create(new MessageRequest(
            'claude-sonnet-4-6',
            1024,
            [['role' => 'user', 'content' => 'hi']],
            [(new WebSearchTool())->definition()],
        ));

        $body = $this->firstPayload();

        // camelCase in, snake_case out: the SDK performs the mapping, including
        // `inputSchema` -> `input_schema`. Asserting the wire names is what
        // proves the port still speaks the API the book prints.
        self::assertSame('claude-sonnet-4-6', $body['model']);
        self::assertSame(1024, $body['max_tokens']);
        self::assertSame('web_search', $body['tools'][0]['name']);
        self::assertSame('object', $body['tools'][0]['input_schema']['type']);
    }

    public function testItOmitsToolsEntirelyOnTheCeilingTurn(): void
    {
        $client = $this->clientReturning(self::textBody('hi'));
        $client->create(new MessageRequest('claude-sonnet-4-6', 1024, [['role' => 'user', 'content' => 'hi']]));

        // The final turn withholds tools so the model must answer in text. An
        // empty array would not do: the API wants the key absent.
        self::assertArrayNotHasKey('tools', $this->firstPayload());
    }

    public function testItParsesATextAnswer(): void
    {
        $client = $this->clientReturning(self::textBody('The answer is 42.'));

        $response = $client->create(new MessageRequest('m', 1, []));

        self::assertSame('The answer is 42.', $response->content->text());
        self::assertFalse($response->isToolUse());
    }

    public function testItParsesAToolUseTurn(): void
    {
        $client = $this->clientReturning(self::blocks(
            [['type' => 'tool_use', 'id' => 'tu_9', 'name' => 'web_search', 'input' => ['query' => 'ReAct']]],
            'tool_use',
        ));

        $response = $client->create(new MessageRequest('m', 1, []));
        $uses = $response->content->toolUses();

        self::assertTrue($response->isToolUse());
        self::assertSame('tu_9', $uses[0]->id);
        self::assertSame(['query' => 'ReAct'], $uses[0]->input);
    }

    public function testItRejectsAToolUseStopReasonWithNoToolUseBlock(): void
    {
        $client = $this->clientReturning(self::blocks(
            [['type' => 'text', 'text' => 'I would like to search']],
            'tool_use',
        ));

        // The one wire contract the SDK does not enforce for us, and the one the
        // loop depends on: if the model stopped to call a tool, the turn has to
        // carry one.
        $this->expectException(MalformedResponseException::class);
        $this->expectExceptionMessageMatches('/without a tool_use block/');
        $client->create(new MessageRequest('m', 1, []));
    }

    public function testANonJsonBodyRaisesRatherThanReturningNonsense(): void
    {
        // Was "it rejects a non-JSON body", which the hand-rolled client did by
        // raising `MalformedResponseException`.
        //
        // What the SDK actually does here is worth knowing, because it is NOT
        // an `APIException`: a 200 whose body is not declared
        // `content-type: application/json` sends the decoder down its streaming
        // path, so it returns a `Generator` and `create()` fails its own return
        // type with a **`TypeError`**. A captive-portal or gateway HTML page is
        // exactly the real-world shape that produces it.
        //
        // That is precisely why {@see SafeClient} catches `\Throwable` and not
        // some tidy provider-exception base class — see the next test.
        $client = $this->clientReturning(new Response(200, [], '<html>gateway error</html>'));

        $this->expectException(\TypeError::class);
        $client->create(new MessageRequest('m', 1, []));
    }

    public function testTheSeamDegradesEvenWhenTheSdkThrowsATypeError(): void
    {
        // The invariant this whole example rests on, tested against the nastiest
        // failure the SDK can produce rather than a convenient one: key present,
        // call dies, and the caller still gets the same deterministic trace with
        // no provider error text in it.
        $safe = new SafeClient(
            $this->clientReturning(new Response(200, [], '<html>gateway error</html>')),
            new OfflineClient(),
        );

        $response = $safe->create(new MessageRequest('m', 1, []));

        self::assertSame((new OfflineClient())->create(new MessageRequest('m', 1, []))->content->text(), $response->content->text());
        self::assertStringNotContainsStringIgnoringCase('gateway', $response->content->text());
    }

    public function testAPayloadWithoutContentRaisesRatherThanReturningAnEmptyTurn(): void
    {
        // Was "it rejects a payload without content". Same reasoning: the SDK
        // hydrates a typed `Message`, so a body missing `content` fails inside
        // the SDK before reaching this example's validation. What still matters
        // — and what this pins — is that it FAILS. A silently empty turn would
        // send the loop spinning to `MAX_ITER` for no reason.
        $client = $this->clientReturning(new Response(
            200,
            ['content-type' => 'application/json'],
            '{"stop_reason":"end_turn"}',
        ));

        $this->expectException(\Throwable::class);
        $client->create(new MessageRequest('m', 1, []));
    }

    public function testANonTwoHundredReplyRaisesATypedSdkException(): void
    {
        $client = $this->clientReturning(new Response(
            429,
            ['content-type' => 'application/json'],
            (string) json_encode(['type' => 'error', 'error' => ['type' => 'rate_limit_error', 'message' => 'slow down']]),
        ));

        // Status narrowing used to be hand-written here. It is the SDK's job
        // now, and it raises a distinct exception class per status.
        $this->expectException(APIException::class);
        $client->create(new MessageRequest('m', 1, []));
    }

    public function testAFailedCallIsNotRetried(): void
    {
        // Pins `MAX_RETRIES = 0`. The SDK's default is two attempts with
        // *sleeping* backoff; leaving that on would quietly stretch each
        // iteration of a loop whose entire safety story is a bounded iteration
        // count.
        $client = $this->clientReturning(new Response(
            500,
            ['content-type' => 'application/json'],
            (string) json_encode(['type' => 'error', 'error' => ['type' => 'api_error', 'message' => 'boom']]),
        ));

        try {
            $client->create(new MessageRequest('m', 1, []));
        } catch (\Throwable) {
            // The assertion is the request count, not the exception type.
        }

        self::assertCount(1, $this->sent);
    }

    public function testItReportsItselfAsLive(): void
    {
        self::assertTrue($this->clientReturning(self::textBody('x'))->isLive());
    }

    private function clientReturning(Response $response): AnthropicClient
    {
        // `new HandlerStack` rather than `HandlerStack::create()`: no default
        // middleware, so nothing sits between the SDK and the assertion.
        $stack = new HandlerStack(new MockHandler([$response]));
        $stack->push(fn (callable $next): callable => function (RequestInterface $request, array $options) use ($next) {
            $this->sent[] = $request;

            return $next($request, $options);
        });

        // `http_errors => false` so Guzzle hands 4xx/5xx to the SDK instead of
        // throwing first — the point is to observe the SDK's own error mapping.
        $guzzle = new Client(['handler' => $stack, 'http_errors' => false]);

        return new AnthropicClient((new ClientFactory($guzzle))->sdk('sk-test'));
    }

    /** @return array<string, mixed> the decoded body of the first request */
    private function firstPayload(): array
    {
        $decoded = json_decode((string) $this->sent[0]->getBody(), true, 512, JSON_THROW_ON_ERROR);

        return is_array($decoded) ? $decoded : [];
    }

    private static function textBody(string $text): Response
    {
        return self::blocks([['type' => 'text', 'text' => $text]], 'end_turn');
    }

    /**
     * A complete Messages envelope.
     *
     * Complete on purpose: the SDK hydrates the whole `Message` model, so a
     * fixture that omits `usage` or `stop_sequence` fails for a reason that has
     * nothing to do with the behaviour under test.
     *
     * @param list<array<string, mixed>> $content
     */
    private static function blocks(array $content, string $stopReason): Response
    {
        $body = (string) json_encode([
            'id' => 'msg_test',
            'type' => 'message',
            'role' => 'assistant',
            'model' => 'claude-sonnet-4-6',
            'content' => $content,
            'stop_reason' => $stopReason,
            'stop_sequence' => null,
            'usage' => ['input_tokens' => 1, 'output_tokens' => 1],
        ]);

        return new Response(200, ['content-type' => 'application/json'], $body);
    }
}
