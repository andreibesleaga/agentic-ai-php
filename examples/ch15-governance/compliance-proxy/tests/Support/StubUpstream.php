<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch15\ComplianceProxy\Support;

use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Slim\Psr7\Factory\ResponseFactory;

/**
 * A local stand-in for the LLM provider, injected as the PSR-18 client.
 *
 * No socket is opened and no port is bound — which is why this suite never
 * sleeps, never polls for readiness and never needs a key. It also records the
 * requests it received, so a test can assert what the upstream actually saw
 * rather than what the proxy claims it sent.
 */
final class StubUpstream implements ClientInterface
{
    /** @var list<RequestInterface> */
    public array $requests = [];

    /** @var callable(RequestInterface): ResponseInterface */
    private $responder;

    /** @param (callable(RequestInterface): ResponseInterface)|null $responder */
    public function __construct(?callable $responder = null)
    {
        $this->responder = $responder ?? self::chatCompletion();
    }

    /** @param callable(RequestInterface): ResponseInterface $responder */
    public function respondWith(callable $responder): void
    {
        $this->responder = $responder;
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $this->requests[] = $request;

        return ($this->responder)($request);
    }

    public function lastRequestBody(): string
    {
        return (string) $this->requests[count($this->requests) - 1]->getBody();
    }

    /** The default: the same payload the TypeScript mock upstream returns. */
    public static function chatCompletion(): callable
    {
        return self::json(200, [
            'id' => 'chatcmpl-test',
            'object' => 'chat.completion',
            'choices' => [['message' => ['role' => 'assistant', 'content' => 'Hello from mock!']]],
            'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 5, 'total_tokens' => 15],
        ]);
    }

    public static function json(int $status, mixed $body): callable
    {
        return self::raw($status, 'application/json', json_encode($body, JSON_THROW_ON_ERROR));
    }

    public static function raw(int $status, string $contentType, string $body): callable
    {
        return static function (RequestInterface $request) use ($status, $contentType, $body): ResponseInterface {
            unset($request);
            $response = (new ResponseFactory())->createResponse($status);
            if ($contentType !== '') {
                $response = $response->withHeader('Content-Type', $contentType);
            }
            $response->getBody()->write($body);

            return $response;
        };
    }

    public static function unreachable(string $message = 'network down'): callable
    {
        return static function (RequestInterface $request) use ($message): ResponseInterface {
            unset($request);

            throw new TransportFailure($message);
        };
    }
}
