<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch13\PersonalAgent\Unit;

use AgenticAi\Ch13\PersonalAgent\Budget;
use AgenticAi\Ch13\PersonalAgent\BudgetOptions;
use AgenticAi\Ch13\PersonalAgent\BudgetReason;
use AgenticAi\Ch13\PersonalAgent\Usage;
use AgenticAi\Tests\Ch13\PersonalAgent\Support\FixedClock;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../Support/FixedClock.php';

/** The three caps, the defaults the TypeScript original ships, and a clock that never ticks by itself. */
final class BudgetTest extends TestCase
{
    private FixedClock $clock;

    protected function setUp(): void
    {
        $this->clock = new FixedClock();
    }

    #[Test]
    public function a_fresh_budget_has_blown_no_cap(): void
    {
        self::assertNull($this->budget()->exceeded());
    }

    #[Test]
    public function it_defaults_to_the_typescript_originals_numbers(): void
    {
        $budget = $this->budget();

        self::assertSame(50_000, $budget->maxTokens);
        self::assertSame(6, $budget->maxIterations);
        self::assertSame(30_000.0, $budget->deadline);
    }

    #[Test]
    public function it_charges_both_halves_of_a_calls_usage(): void
    {
        $budget = $this->budget();
        $budget->charge(new Usage(inputTokens: 100, outputTokens: 40));
        $budget->charge(new Usage(inputTokens: 10, outputTokens: 1));

        self::assertSame(151, $budget->snapshot()->tokensUsed);
    }

    #[Test]
    public function it_stops_on_tokens_only_once_the_cap_is_passed_not_when_it_is_reached(): void
    {
        $budget = $this->budget(new BudgetOptions(maxTokens: 100));

        $budget->charge(new Usage(inputTokens: 60, outputTokens: 40));
        self::assertNull($budget->exceeded(), 'landing exactly on the cap is allowed to finish');

        $budget->charge(new Usage(outputTokens: 1));
        self::assertSame(BudgetReason::Tokens, $budget->exceeded());
    }

    #[Test]
    public function it_stops_on_the_iteration_after_the_cap(): void
    {
        $budget = $this->budget(new BudgetOptions(maxIterations: 2));

        $budget->tick();
        $budget->tick();
        self::assertNull($budget->exceeded());

        $budget->tick();
        self::assertSame(BudgetReason::Iterations, $budget->exceeded());
    }

    #[Test]
    public function it_stops_on_wall_clock_without_anyone_sleeping(): void
    {
        $budget = $this->budget(new BudgetOptions(maxWallClockMs: 500));

        $this->clock->advance(500);
        self::assertNull($budget->exceeded());

        $this->clock->advance(1);
        self::assertSame(BudgetReason::Wallclock, $budget->exceeded());
    }

    #[Test]
    public function tokens_are_reported_ahead_of_iterations_and_wall_clock(): void
    {
        $budget = $this->budget(new BudgetOptions(maxTokens: 1, maxIterations: 1, maxWallClockMs: 1));
        $budget->charge(new Usage(inputTokens: 99));
        $budget->tick();
        $budget->tick();
        $this->clock->advance(10);

        self::assertSame(BudgetReason::Tokens, $budget->exceeded());
    }

    #[Test]
    public function the_snapshot_never_reports_negative_time_remaining(): void
    {
        $budget = $this->budget(new BudgetOptions(maxWallClockMs: 10));
        $this->clock->advance(1_000);

        self::assertSame(0.0, $budget->snapshot()->msRemaining);
    }

    #[Test]
    public function the_snapshot_counts_iterations_for_the_llm_call_span(): void
    {
        $budget = $this->budget();
        $budget->tick();
        $budget->tick();

        self::assertSame(2, $budget->snapshot()->iterationsUsed);
    }

    #[Test]
    #[DataProvider('reasons')]
    public function every_reason_has_the_detail_string_the_channel_prints(
        BudgetReason $reason,
        string $expected,
    ): void {
        self::assertSame($expected, $reason->detail());
    }

    /** @return iterable<string, array{BudgetReason, string}> */
    public static function reasons(): iterable
    {
        yield 'tokens' => [BudgetReason::Tokens, 'token budget exhausted'];
        yield 'iterations' => [BudgetReason::Iterations, 'iteration budget exhausted'];
        yield 'wallclock' => [BudgetReason::Wallclock, 'wall-clock budget exhausted'];
    }

    private function budget(BudgetOptions $options = new BudgetOptions()): Budget
    {
        return new Budget($this->clock, $options);
    }
}
