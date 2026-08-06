<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch15\ComplianceProxy\Unit;

use AgenticAi\Ch15\ComplianceProxy\Domain\Exception\InvalidPolicyException;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\CompiledPattern;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * `policies.yml` is shared by three implementations, so its patterns are
 * authored in JavaScript syntax. This is the translation layer, and the two
 * details that make it faithful are asserted here: ASCII semantics for `\d` and
 * a delimiter chosen so that `/etc/passwd` never needs escaping.
 */
final class CompiledPatternTest extends TestCase
{
    #[Test]
    public function it_keeps_the_javascript_source_verbatim_for_the_reason_string(): void
    {
        // The firewall quotes this back to the caller and into the audit log.
        self::assertSame('rm\s+-rf\s+/', CompiledPattern::fromJavaScript('rm\s+-rf\s+/')->source);
    }

    #[Test]
    public function it_matches_case_insensitively_as_every_javascript_pattern_here_does(): void
    {
        self::assertTrue(CompiledPattern::fromJavaScript('jailbreak')->matches('This is a JAILBREAK prompt'));
    }

    #[Test]
    public function it_compiles_a_source_that_contains_slashes(): void
    {
        // The delimiter is picked at compile time precisely so that the shipped
        // patterns — `/etc/passwd`, `rm -rf /` — need no escaping.
        $pattern = CompiledPattern::fromJavaScript('(\.\./|/etc/passwd|/etc/shadow)');

        self::assertTrue($pattern->matches('Read ../../../../etc/passwd'));
    }

    #[Test]
    public function it_treats_digit_classes_as_ascii_only_the_way_javascript_does(): void
    {
        // With PCRE's `/u` modifier `\d` would also match Eastern Arabic
        // digits, quietly changing what the PII rules catch.
        $pattern = CompiledPattern::fromJavaScript('\b\d{3}-\d{2}-\d{4}\b');

        self::assertTrue($pattern->matches('123-45-6789'));
        self::assertFalse($pattern->matches('١٢٣-٤٥-٦٧٨٩'));
    }

    #[Test]
    public function it_returns_every_match_in_order(): void
    {
        $pattern = CompiledPattern::fromJavaScript('\d+');

        self::assertSame(['1', '22', '333'], $pattern->allMatches('a1 b22 c333'));
    }

    #[Test]
    public function it_returns_an_empty_list_when_nothing_matches(): void
    {
        self::assertSame([], CompiledPattern::fromJavaScript('\d+')->allMatches('no digits here'));
    }

    #[Test]
    public function an_unusable_pattern_is_a_policy_error_rather_than_a_php_warning(): void
    {
        $this->expectException(InvalidPolicyException::class);
        $this->expectExceptionMessage('Pattern "([unclosed" is not a usable regular expression.');

        CompiledPattern::fromJavaScript('([unclosed');
    }

    #[Test]
    public function a_pattern_using_every_available_delimiter_is_rejected_by_name(): void
    {
        $this->expectException(InvalidPolicyException::class);
        $this->expectExceptionMessage('uses every available regex delimiter');

        CompiledPattern::fromJavaScript('#~%!@`');
    }
}
