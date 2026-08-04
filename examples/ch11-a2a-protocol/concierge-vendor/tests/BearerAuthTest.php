<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch11\ConciergeVendor;

use AgenticAi\Ch11\ConciergeVendor\BearerAuth;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The truth table of `authorized()` in vendor.ts, case for case. */
#[CoversClass(BearerAuth::class)]
final class BearerAuthTest extends TestCase
{
    /** @return iterable<string, array{string|null, bool}> */
    public static function headers(): iterable
    {
        yield 'exact match' => ['Bearer dev-token', true];
        yield 'no header at all' => [null, false];
        yield 'empty header' => ['', false];
        yield 'bare token, no scheme' => ['dev-token', false];
        yield 'wrong token' => ['Bearer nope', false];
        yield 'token is a prefix of the expected one' => ['Bearer dev-tok', false];
        yield 'wrong scheme' => ['Basic dev-token', false];
        yield 'scheme is case sensitive' => ['bearer dev-token', false];
        yield 'trailing junk after the token' => ['Bearer dev-token extra', false];
    }

    #[DataProvider('headers')]
    public function test_it_accepts_only_the_exact_bearer_token(?string $header, bool $expected): void
    {
        self::assertSame($expected, (new BearerAuth('dev-token'))->authorize($header));
    }

    public function test_it_defaults_to_the_dev_token_when_the_environment_is_unset(): void
    {
        $previous = getenv('VENDOR_BEARER_TOKEN');
        putenv('VENDOR_BEARER_TOKEN');

        try {
            $auth = BearerAuth::fromEnvironment();
        } finally {
            if (is_string($previous)) {
                putenv('VENDOR_BEARER_TOKEN=' . $previous);
            }
        }

        self::assertTrue($auth->authorize('Bearer ' . BearerAuth::DEFAULT_TOKEN));
    }

    public function test_it_honours_a_token_from_the_environment(): void
    {
        $previous = getenv('VENDOR_BEARER_TOKEN');
        putenv('VENDOR_BEARER_TOKEN=s3cret');

        try {
            $auth = BearerAuth::fromEnvironment();
        } finally {
            putenv(is_string($previous) ? 'VENDOR_BEARER_TOKEN=' . $previous : 'VENDOR_BEARER_TOKEN');
        }

        self::assertTrue($auth->authorize('Bearer s3cret'));
        self::assertFalse($auth->authorize('Bearer ' . BearerAuth::DEFAULT_TOKEN));
    }
}
