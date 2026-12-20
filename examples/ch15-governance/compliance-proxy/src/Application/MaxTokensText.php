<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Application;

use AgenticAi\Ch15\ComplianceProxy\Domain\Exception\MalformedDataException;
use JsonException;
use stdClass;

/**
 * Adds `max_tokens` to a request's JSON text.
 *
 * When the request has no `max_tokens` member, the member is written in after
 * the opening brace and every other byte stays as the caller sent it, so no
 * field the proxy does not police is re-encoded (a PHP round trip would turn a
 * very large integer into a float). Only a request that sends `"max_tokens":
 * null` is decoded and encoded again, because that member has to be replaced.
 */
final class MaxTokensText
{
    private const int FLAGS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR;

    /** @throws MalformedDataException when the text is not a JSON object */
    public static function add(string $json, int $maxTokens): string
    {
        $decoded = self::decodeObject($json);
        if (property_exists($decoded, 'max_tokens')) {
            $decoded->max_tokens = $maxTokens;

            return json_encode($decoded, self::FLAGS);
        }

        $open = (int) strpos($json, '{') + 1;
        $rest = substr($json, $open);
        $separator = str_starts_with(ltrim($rest), '}') ? '' : ',';

        return substr($json, 0, $open) . '"max_tokens":' . $maxTokens . $separator . $rest;
    }

    private static function decodeObject(string $json): stdClass
    {
        try {
            $decoded = json_decode($json, false, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new MalformedDataException('Not valid JSON: ' . $exception->getMessage(), 0, $exception);
        }
        if (!$decoded instanceof stdClass) {
            throw new MalformedDataException('Not a JSON object');
        }

        return $decoded;
    }
}
