<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch13\PersonalAgent\Integration;

use AgenticAi\Ch13\PersonalAgent\ImageMime;
use AgenticAi\Ch13\PersonalAgent\Llm\ImageBlock;
use AgenticAi\Ch13\PersonalAgent\Llm\LlmCallResult;
use AgenticAi\Ch13\PersonalAgent\Llm\LlmClientFactory;
use AgenticAi\Ch13\PersonalAgent\Llm\LlmMessage;
use AgenticAi\Ch13\PersonalAgent\Llm\LlmProfile;
use AgenticAi\Ch13\PersonalAgent\Llm\OfflineLlmClient;
use AgenticAi\Ch13\PersonalAgent\Llm\SafeLlmClient;
use AgenticAi\Ch13\PersonalAgent\Llm\SdkLlmClient;
use AgenticAi\Ch13\PersonalAgent\Llm\TextBlock;
use AgenticAi\Ch13\PersonalAgent\Llm\ToolResultBlock;
use AgenticAi\Ch13\PersonalAgent\Llm\ToolUseBlock;
use AgenticAi\Ch13\PersonalAgent\RunConfig;
use Anthropic\Core\Exceptions\APIException;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;

/**
 * The live adapter driven by canned HTTP.
 *
 * The official SDK does the sending, but it sends through a Guzzle
 * `MockHandler` injected via {@see LlmClientFactory} — the same class
 * production uses — so the URL, the headers and the JSON asserted below are the
 * ones a real run would produce. Nothing leaves the process.
 *
 * Every canned response carries `content-type: application/json`. Without that
 * header the SDK's decoder takes its streaming path, hands back a `Generator`,
 * and `create()` fails its own return type with a `TypeError`. That trap has a
 * test of its own further down, because it is the reason
 * {@see SafeLlmClient} catches `\Throwable` rather than a tidy provider base
 * class.
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects") a wire-format test names every block
 * type the wire carries; the limit is enforced without exception on src/ and bin/.
 * @SuppressWarnings("PHPMD.TooManyPublicMethods") one wire-format guarantee per test.
 */
final class SdkLlmClientTest extends TestCase
{
    /** @var list<RequestInterface> every request the SDK sent, in order */
    private array $sent = [];

    #[Test]
    public function it_posts_to_the_messages_endpoint_with_the_credentials_production_uses(): void
    {
        $this->clientReturning(self::textBody('hi'))->call(self::profile(), [self::user('hi')]);

        $request = $this->sent[0];
        self::assertSame('POST', $request->getMethod());
        self::assertSame('https://api.anthropic.com/v1/messages', (string) $request->getUri());
        self::assertSame('sk-test', $request->getHeaderLine('x-api-key'));
        // The SDK owns the `anthropic-version` pin — one of the things adopting
        // it buys, since that header cannot drift out of date here.
        self::assertNotSame('', $request->getHeaderLine('anthropic-version'));
    }

    #[Test]
    public function it_sends_the_model_the_system_prompt_the_tool_and_the_token_cap(): void
    {
        $this->clientReturning(self::textBody('hi'))->call(self::profile(), [self::user('hi')]);
        $body = $this->firstPayload();

        // camelCase in, snake_case out: the SDK performs the mapping, including
        // `inputSchema` -> `input_schema`.
        self::assertSame('claude-haiku-4-5', $body['model']);
        self::assertSame(1024, $body['max_tokens']);
        self::assertSame(RunConfig::SYSTEM_PROMPT, $body['system']);
        self::assertSame('read_text_file', $body['tools'][0]['name']);
        self::assertSame(['path'], $body['tools'][0]['input_schema']['required']);
    }

    #[Test]
    public function an_attached_image_reaches_the_wire_as_a_base64_source_block(): void
    {
        // The multi-modal criterion, checked where it actually matters — on the
        // request the provider would receive.
        $this->clientReturning(self::textBody('a cat'))->call(self::profile(), [
            LlmMessage::fromUser([new TextBlock('what is this?'), new ImageBlock(ImageMime::Png, 'aGVsbG8=')]),
        ]);

        $image = $this->firstPayload()['messages'][0]['content'][1];

        self::assertSame('image', $image['type']);
        self::assertSame('base64', $image['source']['type']);
        self::assertSame('image/png', $image['source']['media_type']);
        self::assertSame('aGVsbG8=', $image['source']['data']);
    }

    #[Test]
    public function a_tool_result_turn_carries_its_id_and_its_error_flag(): void
    {
        $this->clientReturning(self::textBody('sorry'))->call(self::profile(), [
            self::user('read ../secrets'),
            LlmMessage::fromAssistant([new ToolUseBlock('t1', 'read_text_file', ['path' => '../secrets'])]),
            LlmMessage::fromUser([new ToolResultBlock('t1', 'Sandbox rejected read: denied', isError: true)]),
        ]);

        $messages = $this->firstPayload()['messages'];

        self::assertSame('assistant', $messages[1]['role']);
        self::assertSame('t1', $messages[1]['content'][0]['id']);
        self::assertSame('user', $messages[2]['role']);
        self::assertSame('t1', $messages[2]['content'][0]['tool_use_id']);
        self::assertTrue($messages[2]['content'][0]['is_error']);
    }

    #[Test]
    public function it_reads_back_a_text_answer_with_its_usage(): void
    {
        $result = $this->clientReturning(self::textBody('The answer is 42.'))
            ->call(self::profile(), [self::user('hi')]);

        self::assertSame('The answer is 42.', $result->text());
        self::assertSame(LlmCallResult::STOP_END_TURN, $result->stopReason);
        self::assertSame(3, $result->usage->total());
    }

    #[Test]
    public function it_reads_back_a_tool_use_turn_already_hydrated(): void
    {
        $result = $this->clientReturning(self::blocks(
            [['type' => 'tool_use', 'id' => 'tu_9', 'name' => 'read_text_file', 'input' => ['path' => 'notes.md']]],
            'tool_use',
        ))->call(self::profile(), [self::user('hi')]);

        $use = $result->toolUses()[0];
        self::assertSame(LlmCallResult::STOP_TOOL_USE, $result->stopReason);
        self::assertSame('tu_9', $use->id);
        self::assertSame('notes.md', $use->stringArgument('path'));
    }

    #[Test]
    public function a_block_kind_this_agent_does_not_understand_is_dropped_rather_than_fatal(): void
    {
        // Providers add block types. An agent that dies on one it has never seen
        // is a fragile agent.
        $result = $this->clientReturning(self::blocks(
            [['type' => 'thinking', 'thinking' => 'hmm', 'signature' => 'sig'], ['type' => 'text', 'text' => 'done']],
            'end_turn',
        ))->call(self::profile(), [self::user('hi')]);

        self::assertSame('done', $result->text());
        self::assertCount(1, $result->content);
    }

    #[Test]
    public function it_reports_itself_as_live(): void
    {
        self::assertTrue($this->clientReturning(self::textBody('x'))->isLive());
    }

    #[Test]
    public function a_non_json_body_kills_the_call_with_a_type_error_not_an_api_exception(): void
    {
        // A captive portal or a gateway HTML page is exactly the shape that
        // produces this, and it is why the fallback arm below is broad.
        $client = $this->clientReturning(new Response(200, [], '<html>gateway error</html>'));

        $this->expectException(\TypeError::class);
        $client->call(self::profile(), [self::user('hi')]);
    }

    #[Test]
    public function a_non_two_hundred_reply_raises_a_typed_sdk_exception(): void
    {
        $client = $this->clientReturning(new Response(
            429,
            ['content-type' => 'application/json'],
            (string) json_encode(['type' => 'error', 'error' => ['type' => 'rate_limit_error', 'message' => 'slow down']]),
        ));

        $this->expectException(APIException::class);
        $client->call(self::profile(), [self::user('hi')]);
    }

    #[Test]
    public function a_failed_call_is_not_retried(): void
    {
        // Pins `MAX_RETRIES = 0`. The SDK's default is two attempts with
        // *sleeping* backoff, which would quietly turn this example's
        // wall-clock budget into a suggestion.
        $client = $this->clientReturning(new Response(
            500,
            ['content-type' => 'application/json'],
            (string) json_encode(['type' => 'error', 'error' => ['type' => 'api_error', 'message' => 'boom']]),
        ));

        try {
            $client->call(self::profile(), [self::user('hi')]);
        } catch (\Throwable) {
            // The assertion is the request count, not the exception type.
        }

        self::assertCount(1, $this->sent);
    }

    #[Test]
    public function the_seam_degrades_to_the_scripted_trace_even_on_a_type_error(): void
    {
        // The invariant the whole example rests on, tested against the nastiest
        // failure the SDK can produce rather than a convenient one: key present,
        // call dies, and the caller still gets the deterministic output with no
        // provider error text anywhere in it.
        $safe = new SafeLlmClient(
            $this->clientReturning(new Response(200, [], '<html>gateway error</html>')),
            new OfflineLlmClient(),
        );

        $degraded = $safe->call(self::profile(), [self::user("what's in notes.md?")]);
        $offline = (new OfflineLlmClient())->call(self::profile(), [self::user("what's in notes.md?")]);

        self::assertEquals($offline, $degraded);
        self::assertSame('notes.md', $degraded->toolUses()[0]->stringArgument('path'));
    }

    #[Test]
    public function the_degraded_reply_never_leaks_the_providers_error_text(): void
    {
        $safe = new SafeLlmClient(
            $this->clientReturning(new Response(
                401,
                ['content-type' => 'application/json'],
                (string) json_encode([
                    'type' => 'error',
                    'error' => ['type' => 'authentication_error', 'message' => 'invalid x-api-key'],
                ]),
            )),
            new OfflineLlmClient(),
        );

        $result = $safe->call(self::profile(), [
            self::user('summarise notes.md'),
            LlmMessage::fromAssistant([new ToolUseBlock('t1', 'read_text_file', ['path' => 'notes.md'])]),
            LlmMessage::fromUser([new ToolResultBlock('t1', 'buy milk')]),
        ]);

        self::assertStringNotContainsStringIgnoringCase('x-api-key', $result->text());
        self::assertStringContainsString(OfflineLlmClient::OFFLINE_PREFIX, $result->text());
    }

    // ── harness ─────────────────────────────────────────────────────────────

    private function clientReturning(Response $response): SdkLlmClient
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

        return new SdkLlmClient((new LlmClientFactory([], $guzzle))->sdk('sk-test'));
    }

    /** @return array<string, mixed> the decoded body of the first request */
    private function firstPayload(): array
    {
        $decoded = json_decode((string) $this->sent[0]->getBody(), true, 512, \JSON_THROW_ON_ERROR);

        return is_array($decoded) ? $decoded : [];
    }

    private static function user(string $text): LlmMessage
    {
        return LlmMessage::fromUser([new TextBlock($text)]);
    }

    private static function profile(): LlmProfile
    {
        return RunConfig::forModel('claude-haiku-4-5')->profile;
    }

    private static function textBody(string $text): Response
    {
        return self::blocks([['type' => 'text', 'text' => $text]], 'end_turn');
    }

    /**
     * A complete Messages envelope — complete on purpose, because the SDK
     * hydrates the whole `Message` model and a fixture missing `usage` fails
     * for a reason unrelated to the behaviour under test.
     *
     * @param list<array<string, mixed>> $content
     */
    private static function blocks(array $content, string $stopReason): Response
    {
        $body = (string) json_encode([
            'id' => 'msg_test',
            'type' => 'message',
            'role' => 'assistant',
            'model' => 'claude-haiku-4-5',
            'content' => $content,
            'stop_reason' => $stopReason,
            'stop_sequence' => null,
            'usage' => ['input_tokens' => 1, 'output_tokens' => 2],
        ]);

        return new Response(200, ['content-type' => 'application/json'], $body);
    }
}
