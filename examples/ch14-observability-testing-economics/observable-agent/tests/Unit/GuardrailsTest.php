<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch14\ObservableAgent\Unit;

use AgenticAi\Ch14\ObservableAgent\Config;
use AgenticAi\Ch14\ObservableAgent\FixedClock;
use AgenticAi\Ch14\ObservableAgent\Loop\Guardrails;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The guardrail arithmetic on its own — the boundaries, which is where cap
 * logic is actually wrong in practice: off by one, or checked in the wrong
 * order, or measured in the wrong unit.
 */
final class GuardrailsTest extends TestCase
{
    #[Test]
    public function it_pins_the_guardrail_constants_published_in_the_chapter(): void
    {
        self::assertSame(50_000, Config::MAX_TOKENS);
        self::assertSame(8, Config::MAX_ITERATIONS);
        self::assertSame(30_000, Config::MAX_WALL_CLOCK_MS);
        self::assertSame(0.75, Config::DEGRADE_AT);
    }

    #[Test]
    public function nothing_trips_on_a_fresh_run(): void
    {
        self::assertNull($this->guards(0.0)->tripped(0, 0.0));
    }

    #[Test]
    public function the_budget_guard_fires_exactly_at_the_cap(): void
    {
        $guards = $this->guards(0.0);

        self::assertNull($guards->tripped(Config::MAX_TOKENS - 1, 0.0));
        self::assertSame('budget-exhausted', $guards->tripped(Config::MAX_TOKENS, 0.0));
    }

    #[Test]
    public function the_wall_clock_guard_fires_only_once_the_cap_is_passed(): void
    {
        // Exactly at the cap is still inside it — the TypeScript uses `>`.
        self::assertNull($this->guards((float) Config::MAX_WALL_CLOCK_MS)->tripped(0, 0.0));
        self::assertSame(
            'wall-clock-exceeded',
            $this->guards(Config::MAX_WALL_CLOCK_MS + 1.0)->tripped(0, 0.0),
        );
    }

    #[Test]
    public function the_budget_guard_wins_when_both_caps_are_blown(): void
    {
        // Order is the TypeScript's: tokens first, because that is the cap the
        // operator is billed for.
        $guards = $this->guards(Config::MAX_WALL_CLOCK_MS * 2.0);

        self::assertSame('budget-exhausted', $guards->tripped(Config::MAX_TOKENS, 0.0));
    }

    #[Test]
    public function the_wall_clock_is_measured_from_the_start_of_the_run(): void
    {
        $guards = $this->guards(Config::MAX_WALL_CLOCK_MS * 2.0);

        // Started late enough that only half the cap has elapsed.
        self::assertNull($guards->tripped(0, (float) Config::MAX_WALL_CLOCK_MS));
    }

    #[Test]
    public function the_breaker_threshold_is_inclusive_at_exactly_seventy_five_percent(): void
    {
        $guards = $this->guards(0.0);
        $exactly = (int) (Config::MAX_TOKENS * Config::DEGRADE_AT);

        self::assertTrue($guards->mustDegrade($exactly, Config::DEFAULT_PRIMARY_MODEL));
        self::assertFalse($guards->mustDegrade($exactly - 1, Config::DEFAULT_PRIMARY_MODEL));
    }

    #[Test]
    public function it_never_degrades_a_run_that_is_already_degraded(): void
    {
        self::assertFalse($this->guards(0.0)->mustDegrade(Config::MAX_TOKENS, Config::DEFAULT_SMALL_MODEL));
    }

    #[Test]
    public function it_exposes_the_iteration_cap_and_the_model_pair(): void
    {
        $guards = $this->guards(0.0);

        self::assertSame(Config::MAX_ITERATIONS, $guards->maxIterations());
        self::assertSame(Config::DEFAULT_PRIMARY_MODEL, $guards->primaryModel());
        self::assertSame(Config::DEFAULT_SMALL_MODEL, $guards->smallModel());
        self::assertNotSame($guards->primaryModel(), $guards->smallModel());
    }

    #[Test]
    public function it_reads_time_through_the_injected_clock(): void
    {
        self::assertSame(1234.0, $this->guards(1234.0)->nowMs());
    }

    private function guards(float $now): Guardrails
    {
        return new Guardrails(new FixedClock($now));
    }
}
