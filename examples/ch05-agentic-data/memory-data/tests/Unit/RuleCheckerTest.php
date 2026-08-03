<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch05\MemoryData\Unit;

use AgenticAi\Ch05\MemoryData\Validation\Bounds;
use AgenticAi\Ch05\MemoryData\Validation\Rule;
use AgenticAi\Ch05\MemoryData\Validation\RuleChecker;
use AgenticAi\Ch05\MemoryData\Validation\RuleType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The miniature schema kernel, checked directly. Every rule type and every
 * bound shape, because these forty lines are the substitute for the whole
 * validation library the TypeScript original imports.
 */
final class RuleCheckerTest extends TestCase
{
    private RuleChecker $checker;

    protected function setUp(): void
    {
        $this->checker = new RuleChecker();
    }

    /** @param list<string> $allowed */
    #[Test]
    #[DataProvider('acceptedValues')]
    public function it_accepts_valid_values(RuleType $type, mixed $value, ?Bounds $bounds, array $allowed = []): void
    {
        $rule = new Rule('field', $type, $bounds, $allowed);

        self::assertNull($this->checker->violation($rule, $value));
    }

    /** @return array<string, array{RuleType, mixed, Bounds|null, 2?: list<string>}> */
    public static function acceptedValues(): array
    {
        return [
            'unbounded text' => [RuleType::Text, 'anything', null],
            'text at the lower bound' => [RuleType::Text, 'abcdefghij', new Bounds(10)],
            'number in range' => [RuleType::Number, 0.5, new Bounds(0, 1)],
            'integer in range' => [RuleType::Number, 1, new Bounds(0, 1)],
            'unbounded number' => [RuleType::Number, -273.15, null],
            'canonical uuid' => [RuleType::Uuid, '123e4567-e89b-12d3-a456-426614174000', null],
            'uppercase uuid' => [RuleType::Uuid, '123E4567-E89B-12D3-A456-426614174000', null],
            'empty list within bounds' => [RuleType::TextList, [], new Bounds(0, 3)],
            'list at the upper bound' => [RuleType::TextList, ['a', 'b', 'c'], new Bounds(0, 3)],
            'unbounded list' => [RuleType::TextList, ['a'], null],
        ];
    }

    /** @param list<string> $allowed */
    #[Test]
    #[DataProvider('rejectedValues')]
    public function it_reports_a_readable_violation(RuleType $type, mixed $value, string $expected, ?Bounds $bounds = null): void
    {
        $rule = new Rule('field', $type, $bounds, ['technology', 'science']);

        self::assertSame($expected, $this->checker->violation($rule, $value));
    }

    /** @return array<string, array{RuleType, mixed, string, 3?: Bounds}> */
    public static function rejectedValues(): array
    {
        return [
            'non-string text' => [RuleType::Text, 42, 'expected a string'],
            'text too short' => [RuleType::Text, 'abc', 'expected at least 10 characters', new Bounds(10)],
            'text too long' => [RuleType::Text, 'abcdef', 'expected between 1 and 4 characters', new Bounds(1, 4)],
            'non-numeric number' => [RuleType::Number, 'x', 'expected a number'],
            'boolean number' => [RuleType::Number, true, 'expected a number'],
            'null number' => [RuleType::Number, null, 'expected a number'],
            'number above range' => [RuleType::Number, 1.5, 'expected a number between 0 and 1', new Bounds(0, 1)],
            'number below floor' => [RuleType::Number, -1.0, 'expected a number at least 0', new Bounds(0)],
            'malformed uuid' => [RuleType::Uuid, 'not-a-uuid', 'expected a UUID string'],
            'non-string uuid' => [RuleType::Uuid, 42, 'expected a UUID string'],
            'unknown enum value' => [RuleType::Enum, 'finance', 'expected one of technology, science'],
            'non-string enum value' => [RuleType::Enum, null, 'expected one of technology, science'],
            'list with a non-string' => [RuleType::TextList, ['a', 7], 'expected a list of strings'],
            'not a list at all' => [RuleType::TextList, 'a', 'expected a list of strings'],
            'list too long' => [RuleType::TextList, ['a', 'b'], 'expected between 0 and 1 items', new Bounds(0, 1)],
        ];
    }

    #[Test]
    public function bounds_describe_themselves_without_trailing_zeros(): void
    {
        self::assertSame('at least 10', (new Bounds(10))->describe());
        self::assertSame('between 0 and 1', (new Bounds(0, 1))->describe());
        self::assertSame('between 0.5 and 2.25', (new Bounds(0.5, 2.25))->describe());
    }

    #[Test]
    public function bounds_are_inclusive_at_both_ends(): void
    {
        $bounds = new Bounds(0, 1);

        self::assertFalse($bounds->excludes(0.0));
        self::assertFalse($bounds->excludes(1.0));
        self::assertTrue($bounds->excludes(-0.0001));
        self::assertTrue($bounds->excludes(1.0001));
    }

    #[Test]
    public function an_open_ended_bound_has_no_ceiling(): void
    {
        $bounds = new Bounds(1);

        self::assertFalse($bounds->excludes(1e9));
        self::assertTrue($bounds->excludes(0.0));
    }
}
