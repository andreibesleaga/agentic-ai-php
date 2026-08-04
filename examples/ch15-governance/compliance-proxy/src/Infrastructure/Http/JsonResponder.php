<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Infrastructure\Http;

use AgenticAi\Ch15\ComplianceProxy\Domain\PipelineResult;
use AgenticAi\Ch15\ComplianceProxy\Domain\PolicyViolation;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\Json;
use Psr\Http\Message\ResponseInterface;

/**
 * Every response this proxy writes, in one place.
 *
 * Error bodies are `{error, message}` and never carry an exception message from
 * inside the process — the shapes below are the whole vocabulary an agent sees.
 */
final class JsonResponder
{
    /** @param array<array-key, mixed> $payload */
    public static function write(ResponseInterface $response, int $status, array $payload): ResponseInterface
    {
        $response->getBody()->write(Json::encode($payload));

        return $response->withStatus($status)->withHeader('Content-Type', 'application/json');
    }

    public static function error(ResponseInterface $response, int $status, string $error, string $message): ResponseInterface
    {
        return self::write($response, $status, ['error' => $error, 'message' => $message]);
    }

    public static function blocked(ResponseInterface $response, PipelineResult $result): ResponseInterface
    {
        return self::write($response, $result->statusCode, [
            'error' => 'ComplianceBlocked',
            'message' => $result->reason,
            'violations' => PolicyViolation::messages($result->violations),
        ]);
    }

    public static function rateLimited(ResponseInterface $response, float $retryAfterMs): ResponseInterface
    {
        $seconds = (int) ceil($retryAfterMs / 1000);

        return self::write($response, 429, [
            'error' => 'RateLimited',
            'message' => "Rate limit exceeded. Retry after {$seconds}s",
            'statusCode' => 429,
        ]);
    }

    /** Relays the upstream body verbatim, plus the EU AI Act transparency headers. */
    public static function upstream(ResponseInterface $response, UpstreamResponse $upstream): ResponseInterface
    {
        $response->getBody()->write(Json::encodeValue($upstream->body));
        $response = $response->withStatus($upstream->status)->withHeader('Content-Type', 'application/json');

        foreach ($upstream->headers as $name => $value) {
            $response = $response->withHeader($name, $value);
        }

        return $response;
    }
}
