<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch15\ComplianceProxy\Unit;

use AgenticAi\Ch15\ComplianceProxy\Domain\NamedPattern;
use AgenticAi\Ch15\ComplianceProxy\Domain\PiiMatch;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\PiiDetector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Port of `tests/unit/pii-detector.test.ts`.
 *
 * The four patterns are copied verbatim from the shared `policies.yml`, so this
 * suite is also the check that a JavaScript regex source keeps its meaning once
 * PHP has compiled it.
 */
final class PiiDetectorTest extends TestCase
{
    private const array PATTERNS = [
        ['email', '[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\\.[a-zA-Z]{2,}'],
        ['ssn', '\\b\\d{3}-\\d{2}-\\d{4}\\b'],
        ['phone', '\\b\\d{3}[-.\\s]?\\d{3}[-.\\s]?\\d{4}\\b'],
        ['credit_card', '\\b\\d{4}[- ]?\\d{4}[- ]?\\d{4}[- ]?\\d{4}\\b'],
    ];

    #[Test]
    #[DataProvider('singleHits')]
    public function it_detects_one_piece_of_pii_and_names_its_type(
        string $text,
        string $type,
        string $value,
    ): void {
        $matches = self::detector()->detect($text);

        self::assertCount(1, $matches);
        self::assertSame($type, $matches[0]->type);
        self::assertSame($value, $matches[0]->value);
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function singleHits(): iterable
    {
        yield 'email address' => ['Contact john@example.com for details', 'email', 'john@example.com'];
        yield 'social security number' => ['SSN: 123-45-6789', 'ssn', '123-45-6789'];
        yield 'phone number' => ['Call me at 555-123-4567', 'phone', '555-123-4567'];
        yield 'credit card number' => ['Card: 4111 1111 1111 1111', 'credit_card', '4111 1111 1111 1111'];
    }

    #[Test]
    public function it_reports_every_type_present_in_one_text(): void
    {
        $matches = self::detector()->detect('Email john@test.com, SSN 123-45-6789');

        $types = array_map(static fn (PiiMatch $match): string => $match->type, $matches);

        self::assertContains('email', $types);
        self::assertContains('ssn', $types);
    }

    #[Test]
    public function it_returns_nothing_for_clean_text(): void
    {
        self::assertSame([], self::detector()->detect('This is a clean message with no PII'));
    }

    #[Test]
    public function it_reports_every_occurrence_of_a_repeated_pattern(): void
    {
        // The TypeScript original compiles with the `g` flag; a rule that found
        // only the first email would under-report what left the building.
        $matches = self::detector()->detect('Write to a@example.com and to b@example.org');

        self::assertCount(2, $matches);
        self::assertSame('a@example.com', $matches[0]->value);
        self::assertSame('b@example.org', $matches[1]->value);
    }

    #[Test]
    public function it_reports_matches_in_pattern_order_not_in_text_order(): void
    {
        // Every email first, then every SSN — the order the policy file lists
        // them in, which is what makes the violation message reproducible.
        $matches = self::detector()->detect('SSN 123-45-6789 belongs to john@example.com');

        self::assertSame(['email', 'ssn'], array_map(static fn (PiiMatch $m): string => $m->type, $matches));
    }

    #[Test]
    public function a_detector_configured_with_no_patterns_finds_nothing(): void
    {
        self::assertSame([], (new PiiDetector([]))->detect('john@example.com'));
    }

    private static function detector(): PiiDetector
    {
        return new PiiDetector(array_map(
            static fn (array $pattern): NamedPattern => new NamedPattern($pattern[0], $pattern[1]),
            self::PATTERNS,
        ));
    }
}
