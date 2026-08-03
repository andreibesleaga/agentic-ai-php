<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch14\ObservableAgent\Support;

use AgenticAi\Ch14\ObservableAgent\Verification\AnthropicClient;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\HttpFactory;
use Psr\Http\Message\RequestInterface;

/**
 * The vendored Anthropic client wired to a Guzzle mock handler, with a
 * middleware that keeps every request it sent.
 *
 * A real adapter over a fake socket: the JSON, the headers and the URL are all
 * genuinely produced by production code, and nothing leaves the process.
 */
final class MockedAnthropic
{
    /** @var list<RequestInterface> every request the client sent, in order */
    public array $sent = [];

    public readonly AnthropicClient $client;

    /** @param list<\Psr\Http\Message\ResponseInterface|\Throwable> $queue */
    public function __construct(array $queue, string $apiKey = 'sk-or-test')
    {
        // `new HandlerStack` rather than `HandlerStack::create()`: no default
        // middleware, so nothing between the client and the assertion.
        $stack = new HandlerStack(new MockHandler($queue));
        $stack->push(fn (callable $next): callable => function (RequestInterface $request, array $options) use ($next) {
            $this->sent[] = $request;

            return $next($request, $options);
        });

        $factory = new HttpFactory();
        $this->client = new AnthropicClient(
            new GuzzleClient(['handler' => $stack, 'http_errors' => false]),
            $factory,
            $factory,
            $apiKey,
        );
    }

    public function firstRequest(): RequestInterface
    {
        return $this->sent[0];
    }
}
