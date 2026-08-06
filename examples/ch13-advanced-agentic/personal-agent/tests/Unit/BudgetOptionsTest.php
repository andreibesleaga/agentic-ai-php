<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch13\PersonalAgent\Unit;

use AgenticAi\Ch13\PersonalAgent\BudgetOptions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Reading the three overrides out of the environment, and ignoring nonsense rather than dying on it. */
final class BudgetOptionsTest extends TestCase
{
    #[Test]
    public function an_empty_environment_yields_the_defaults(): void
    {
        $options = BudgetOptions::fromEnvironment([]);

        self::assertSame(50_000, $options->tokens());
        self::assertSame(6, $options->iterations());
        self::assertSame(30_000, $options->wallClockMs());
    }

    #[Test]
    public function it_reads_all_three_overrides(): void
    {
        $options = BudgetOptions::fromEnvironment([
            BudgetOptions::MAX_TOKENS_VAR => '1234',
            BudgetOptions::MAX_ITERATIONS_VAR => '3',
            BudgetOptions::MAX_WALL_CLOCK_MS_VAR => '900',
        ]);

        self::assertSame(1234, $options->tokens());
        self::assertSame(3, $options->iterations());
        self::assertSame(900, $options->wallClockMs());
    }

    #[Test]
    #[DataProvider('rejectedValues')]
    public function a_value_that_is_not_a_positive_integer_falls_back_to_the_default(string $raw): void
    {
        // A typo in a budget variable must not stop the agent starting; it must
        // land it back on the documented default. Same behaviour as the
        // TypeScript original's `Number.isFinite(n) && n > 0` guard.
        $options = BudgetOptions::fromEnvironment([BudgetOptions::MAX_ITERATIONS_VAR => $raw]);

        self::assertSame(6, $options->iterations());
    }

    /** @return iterable<string, array{string}> */
    public static function rejectedValues(): iterable
    {
        yield 'empty' => [''];
        yield 'zero' => ['0'];
        yield 'negative' => ['-4'];
        yield 'not a number' => ['lots'];
        yield 'decimal' => ['2.5'];
    }
}
