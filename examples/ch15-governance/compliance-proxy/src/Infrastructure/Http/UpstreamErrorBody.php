<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Infrastructure\Http;

/**
 * A sanitised stand-in for an upstream error page.
 *
 * The agent gets the upstream's *status* — which it needs, to retry or give up
 * — but never the upstream's *body*, which may be an HTML page, a stack trace,
 * or an error message naming internal hosts. Passing that through would make the
 * proxy an information-disclosure channel.
 */
final class UpstreamErrorBody
{
    /** @return array{error: string, message: string} */
    public static function build(int $status, string $contentType, string $rawBody): array
    {
        return ['error' => 'UpstreamError', 'message' => self::message($status, $contentType, $rawBody)];
    }

    private static function message(int $status, string $contentType, string $rawBody): string
    {
        if (trim($rawBody) === '') {
            return "Upstream returned status {$status} with an empty response body";
        }
        if ($contentType !== '') {
            return "Upstream returned status {$status} with non-JSON content type \"{$contentType}\"";
        }

        return "Upstream returned status {$status} without a JSON response body";
    }
}
