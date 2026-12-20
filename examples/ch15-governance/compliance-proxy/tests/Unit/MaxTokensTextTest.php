<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch15\ComplianceProxy\Unit;

use AgenticAi\Ch15\ComplianceProxy\Application\MaxTokensText;
use AgenticAi\Ch15\ComplianceProxy\Domain\Exception\MalformedDataException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** The role's cap is added to the request text without re-encoding the fields the proxy does not police. */
final class MaxTokensTextTest extends TestCase
{
    #[Test]
    public function every_other_byte_is_kept_as_sent(): void
    {
        $raw = '{"model": "gpt-4o", "seed": 123456789012345678901234567890, "temperature": 1.0}';

        self::assertSame(
            '{"max_tokens":50,"model": "gpt-4o", "seed": 123456789012345678901234567890, "temperature": 1.0}',
            MaxTokensText::add($raw, 50),
        );
    }

    #[Test]
    public function an_empty_object_gets_no_trailing_comma(): void
    {
        self::assertSame('{"max_tokens":50 }', MaxTokensText::add('{ }', 50));
    }

    #[Test]
    public function a_null_max_tokens_is_replaced_not_duplicated(): void
    {
        self::assertSame(
            '{"model":"gpt-4o","max_tokens":50}',
            MaxTokensText::add('{"model":"gpt-4o","max_tokens":null}', 50),
        );
    }

    #[Test]
    public function text_that_is_not_a_json_object_is_refused(): void
    {
        $this->expectException(MalformedDataException::class);

        MaxTokensText::add('[1, 2]', 50);
    }
}
