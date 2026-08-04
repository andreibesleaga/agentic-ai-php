<?php

declare(strict_types=1);

namespace AgenticAi\Ch11\ConciergeVendor;

/**
 * Port of `authorized()` in `src/vendor.ts`.
 *
 * The SDK deliberately has no request-level auth for `message/send` or
 * `message/stream` — A2A leaves the transport's security scheme to the
 * deployment — so the check lives in the `php -S` router, in front of the
 * JSON-RPC engine, exactly where the TypeScript original puts it.
 */
final readonly class BearerAuth
{
    public const string DEFAULT_TOKEN = 'dev-token';

    private const string SCHEME = 'Bearer';

    public function __construct(private string $expectedToken)
    {
    }

    public static function fromEnvironment(): self
    {
        $token = getenv('VENDOR_BEARER_TOKEN');

        return new self($token === false || $token === '' ? self::DEFAULT_TOKEN : $token);
    }

    /** @param string|null $headerValue the raw `Authorization` header, if any */
    public function authorize(?string $headerValue): bool
    {
        if ($headerValue === null) {
            return false;
        }

        $parts = explode(' ', $headerValue);
        if (count($parts) !== 2 || $parts[0] !== self::SCHEME) {
            return false;
        }

        // hash_equals, not ===: token comparison should not leak length or a
        // matching prefix through timing. The TypeScript original uses ===.
        return hash_equals($this->expectedToken, $parts[1]);
    }
}
