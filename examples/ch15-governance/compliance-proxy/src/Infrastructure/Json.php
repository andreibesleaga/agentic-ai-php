<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Infrastructure;

use AgenticAi\Ch15\ComplianceProxy\Domain\Exception\MalformedDataException;
use JsonException;

/**
 * JSON in exactly the dialect JavaScript's `JSON.stringify` emits.
 *
 * This matters more than it looks. The audit hash chain is computed over the
 * serialised record, and the body forwarded upstream is the body that was
 * hashed — so a `/` escaped here but not in TypeScript would make two correct
 * implementations disagree about whether a log had been tampered with.
 * `JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE` is the pair that matches
 * (and matches the Python port's `ensure_ascii=False`).
 */
final class Json
{
    private const int FLAGS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR;

    /** @param array<array-key, mixed> $value */
    public static function encode(array $value): string
    {
        return json_encode($value, self::FLAGS);
    }

    /** Same dialect, for a value that is not necessarily an object or list. */
    public static function encodeValue(mixed $value): string
    {
        return json_encode($value, self::FLAGS);
    }

    /** @throws MalformedDataException on anything that is not a JSON object */
    public static function decodeObject(string $json): ArrayReader
    {
        try {
            $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new MalformedDataException('Body is not valid JSON: ' . $exception->getMessage(), 0, $exception);
        }

        return ArrayReader::from($decoded);
    }

    /**
     * The same JSON object with one integer field set. Other fields, including
     * empty objects, keep their shape.
     *
     * @throws MalformedDataException when the text is not a JSON object
     */
    public static function withInt(string $json, string $key, int $value): string
    {
        $decoded = self::decodeNative($json);
        if (!$decoded instanceof \stdClass) {
            throw new MalformedDataException('Not a JSON object');
        }
        $decoded->{$key} = $value;

        return self::encodeValue($decoded);
    }

    private static function decodeNative(string $json): mixed
    {
        try {
            return json_decode($json, false, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new MalformedDataException('Not valid JSON: ' . $exception->getMessage(), 0, $exception);
        }
    }

    /**
     * Decode without a shape check — used only where the payload is relayed
     * rather than inspected, i.e. the upstream response body.
     *
     * @throws MalformedDataException on invalid JSON
     */
    public static function decodeValue(string $json): mixed
    {
        try {
            return json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new MalformedDataException('Not valid JSON: ' . $exception->getMessage(), 0, $exception);
        }
    }
}
