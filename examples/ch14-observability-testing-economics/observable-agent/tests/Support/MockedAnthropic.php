<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch14\ObservableAgent\Support;

use AgenticAi\Ch14\ObservableAgent\Config;
use AgenticAi\Ch14\ObservableAgent\Verification\AnthropicVerifierClient;
use AgenticAi\Ch14\ObservableAgent\Verification\OfflineVerifierClient;
use AgenticAi\Ch14\ObservableAgent\Verification\VerifierClientFactory;
use Anthropic\Client as AnthropicSdk;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * The official Anthropic SDK wired to a Guzzle mock handler, with a middleware
 * that keeps every request it sent.
 *
 * A real adapter over a fake socket: the JSON, the headers and the URL are all
 * genuinely produced by the SDK *as production configures it* — the mocked
 * PSR-18 transporter is injected through {@see VerifierClientFactory}, the same
 * class `ClientFactory` uses, so nothing about the base URL or the credentials
 * is restated here. Nothing leaves the process.
 *
 * Queued responses must carry `content-type: application/json`. Without it the
 * SDK's decoder hands back a `Generator` (the streaming path) and
 * `messages->create()` fails on its return type — a trap worth meeting in a
 * fixture rather than in production. {@see self::reply()} sets it.
 */
final class MockedAnthropic
{
    /** @var list<RequestInterface> every request the client sent, in order */
    public array $sent = [];

    /** The SDK itself, for tests that assert the wire shape or the raised type. */
    public readonly AnthropicSdk $sdk;

    /** The production lane over that SDK, with the offline fallback attached. */
    public readonly AnthropicVerifierClient $lane;

    /** @param list<ResponseInterface|\Throwable> $queue */
    public function __construct(array $queue, string $apiKey = 'sk-or-test')
    {
        // `new HandlerStack` rather than `HandlerStack::create()`: no default
        // middleware, so nothing between the client and the assertion.
        $stack = new HandlerStack(new MockHandler($queue));
        $stack->push(fn (callable $next): callable => function (RequestInterface $request, array $options) use ($next) {
            $this->sent[] = $request;

            return $next($request, $options);
        });

        $guzzle = new GuzzleClient(['handler' => $stack, 'http_errors' => false]);

        $this->sdk = (new VerifierClientFactory(new Config(), $guzzle))->sdk($apiKey);
        $this->lane = new AnthropicVerifierClient($this->sdk, new OfflineVerifierClient());
    }

    public function firstRequest(): RequestInterface
    {
        return $this->sent[0];
    }

    /** @return array<string, mixed> the decoded body of the first request */
    public function firstPayload(): array
    {
        $decoded = json_decode((string) $this->firstRequest()->getBody(), true);

        return is_array($decoded) ? $decoded : [];
    }

    /** A Messages response carrying one text block. */
    public static function reply(string $text): Response
    {
        return self::blocks([['type' => 'text', 'text' => $text]]);
    }

    /**
     * A Messages response with arbitrary content blocks.
     *
     * The envelope around `content` is complete on purpose: the SDK hydrates
     * the whole `Message` model, so a fixture that omits `usage` or
     * `stop_reason` fails for a reason that has nothing to do with the test.
     *
     * @param list<array<string, mixed>> $content
     */
    public static function blocks(array $content): Response
    {
        $body = (string) json_encode([
            'id' => 'msg_test',
            'type' => 'message',
            'role' => 'assistant',
            'model' => '~openai/gpt-mini-latest',
            'content' => $content,
            'stop_reason' => 'end_turn',
            'stop_sequence' => null,
            'usage' => ['input_tokens' => 1, 'output_tokens' => 1],
        ]);

        return new Response(200, ['content-type' => 'application/json'], $body);
    }

    /** A provider error response — the shape Anthropic's API returns. */
    public static function error(int $status, string $type, string $message): Response
    {
        $body = (string) json_encode(['type' => 'error', 'error' => ['type' => $type, 'message' => $message]]);

        return new Response($status, ['content-type' => 'application/json'], $body);
    }
}
