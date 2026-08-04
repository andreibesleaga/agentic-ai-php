<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Infrastructure\Http;

use AgenticAi\Ch15\ComplianceProxy\Domain\Exception\MalformedDataException;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\Json;
use Psr\Http\Message\ResponseInterface;

/**
 * Decides what, if anything, of an upstream response may be relayed.
 *
 * The rule is "JSON or nothing". A success carrying HTML is a `502`, because a
 * captive portal's login page relayed as a completion becomes model input. A
 * *failure* carrying HTML keeps its status but loses its body, because an
 * upstream error page can name internal hosts.
 */
final class UpstreamBodyReader
{
    private const string JSON_CONTENT_TYPE = '#(^|\s|;)(application/json|[\w.+-]+/[\w.+-]+\+json)(;|$)#i';

    public static function read(ResponseInterface $response): mixed
    {
        $contentType = strtolower($response->getHeaderLine('content-type'));
        $status = $response->getStatusCode();
        $rawBody = (string) $response->getBody();

        if (trim($rawBody) === '') {
            return self::isSuccessful($status)
                ? throw new BadGatewayException('Upstream returned an empty response body')
                : UpstreamErrorBody::build($status, $contentType, $rawBody);
        }

        if (preg_match(self::JSON_CONTENT_TYPE, $contentType) === 1) {
            return self::decode($rawBody);
        }

        if (self::isSuccessful($status)) {
            throw new BadGatewayException(sprintf(
                'Upstream returned unexpected non-JSON content type "%s"',
                $contentType === '' ? 'unknown' : $contentType,
            ));
        }

        return UpstreamErrorBody::build($status, $contentType, $rawBody);
    }

    public static function isSuccessful(int $status): bool
    {
        return $status >= 200 && $status < 300;
    }

    private static function decode(string $rawBody): mixed
    {
        try {
            return Json::decodeValue($rawBody);
        } catch (MalformedDataException $exception) {
            throw new BadGatewayException('Upstream returned invalid JSON', 0, $exception);
        }
    }
}
