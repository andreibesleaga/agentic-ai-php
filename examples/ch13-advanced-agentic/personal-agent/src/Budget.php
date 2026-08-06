<?php

declare(strict_types=1);

namespace AgenticAi\Ch13\PersonalAgent;

/**
 * Per-run budget enforcement — the manuscript §13.10.5 `runConfig` as one small
 * object, so the orchestrator asks a single question after every step:
 * `$budget->exceeded()`.
 *
 * Three caps, three ways a runaway loop ends with a typed reason instead of an
 * unbounded bill: tokens spent, trips round the loop, and wall clock. The clock
 * is a constructor argument, which is what lets a test drive the wall-clock cap
 * to its limit without sleeping for thirty seconds.
 *
 * Port of `src/budget.ts`, same defaults, same comparison operators — note they
 * are strictly-greater-than, so a run that lands exactly on a cap is allowed to
 * finish.
 */
final class Budget
{
    public readonly int $maxTokens;

    public readonly int $maxIterations;

    /** The clock reading past which the run is out of time. */
    public readonly float $deadline;

    private int $tokensUsed = 0;

    private int $iterationsUsed = 0;

    public function __construct(
        private readonly MillisecondClock $clock,
        BudgetOptions $options = new BudgetOptions(),
    ) {
        $this->maxTokens = $options->tokens();
        $this->maxIterations = $options->iterations();
        $this->deadline = $clock->nowMs() + $options->wallClockMs();
    }

    /** Add one model call's tokens to the running total. */
    public function charge(Usage $usage): void
    {
        $this->tokensUsed += $usage->total();
    }

    /** Count one trip round the orchestrator loop. */
    public function tick(): void
    {
        ++$this->iterationsUsed;
    }

    /**
     * Count this trip round the loop, then report the first cap it broke.
     *
     * The order is the whole point and is why this is one method rather than
     * two calls at the call site: charging *before* checking is what makes
     * `maxIterations` a hard stop instead of a limit the loop overshoots by one.
     */
    public function spendIteration(): ?BudgetReason
    {
        $this->tick();

        return $this->exceeded();
    }

    /** The first cap that has been blown, or `null` while all three hold. */
    public function exceeded(): ?BudgetReason
    {
        if ($this->tokensUsed > $this->maxTokens) {
            return BudgetReason::Tokens;
        }
        if ($this->iterationsUsed > $this->maxIterations) {
            return BudgetReason::Iterations;
        }
        if ($this->clock->nowMs() > $this->deadline) {
            return BudgetReason::Wallclock;
        }

        return null;
    }

    public function snapshot(): BudgetSnapshot
    {
        return new BudgetSnapshot(
            tokensUsed: $this->tokensUsed,
            iterationsUsed: $this->iterationsUsed,
            msRemaining: max(0.0, $this->deadline - $this->clock->nowMs()),
        );
    }
}
