<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch04\ResearchLoop\Support;

use Anthropic\Core\Exceptions\APITimeoutException;
use Anthropic\Core\Exceptions\InternalServerException;
use Anthropic\Core\Exceptions\RateLimitException;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Slim\Psr7\Factory\RequestFactory;
use Slim\Psr7\Factory\ResponseFactory;

/**
 * The errors a failed provider call produces, built offline from the SDK's own
 * error classes and in-memory PSR-7 messages.
 */
final readonly class FaultErrors
{
    /** @param string $fault `call_error` (HTTP 500), `timeout` or `rate_limit` (HTTP 429, `retry-after: 1`) */
    public static function for(string $fault): \Throwable
    {
        return match ($fault) {
            'timeout' => new APITimeoutException(self::request()),
            'rate_limit' => new RateLimitException(self::request(), self::response(429, ['retry-after' => '1'])),
            default => new InternalServerException(self::request(), self::response(500)),
        };
    }

    private static function request(): RequestInterface
    {
        return (new RequestFactory())->createRequest('POST', 'https://api.anthropic.com/v1/messages');
    }

    /** @param array<string, string> $headers */
    private static function response(int $status, array $headers = []): ResponseInterface
    {
        $response = (new ResponseFactory())->createResponse($status);
        foreach ($headers as $name => $value) {
            $response = $response->withHeader($name, $value);
        }

        return $response;
    }
}
