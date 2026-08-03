<?php

declare(strict_types=1);

namespace AgenticAi\Ch14\ObservableAgent\Loop;

use AgenticAi\Ch14\ObservableAgent\Clock;
use AgenticAi\Ch14\ObservableAgent\Config;

/**
 * §14.9.1 acceptance (b) and (c): the three hard caps and the circuit breaker.
 *
 * Extracted from the loop so the arithmetic can be read — and tested — on its
 * own, but the *policy* is unchanged from the TypeScript original: the guards
 * are checked at the top of every iteration, before the model is called, and
 * nothing the model says can move them. There is no override parameter, no
 * "unless the user asked nicely", no retry budget. That absence is the design.
 *
 * The order matters and is the TypeScript's: tokens first, then wall clock.
 * A run that has blown both reports `budget-exhausted`, because that is the
 * cap the operator is billed for.
 */
final class Guardrails
{
    public const string BUDGET_EXHAUSTED = 'budget-exhausted';

    public const string WALL_CLOCK_EXCEEDED = 'wall-clock-exceeded';

    public const string ITERATION_CAP = 'iteration-cap';

    public function __construct(
        private readonly Clock $clock,
        private readonly Config $config = new Config(),
    ) {
    }

    public function nowMs(): float
    {
        return $this->clock->nowMs();
    }

    public function maxIterations(): int
    {
        return Config::MAX_ITERATIONS;
    }

    public function primaryModel(): string
    {
        return $this->config->primaryModel();
    }

    public function smallModel(): string
    {
        return $this->config->smallModel();
    }

    /** The reason this run must stop now, or null to keep going. */
    public function tripped(int $totalTokens, float $startedMs): ?string
    {
        if ($totalTokens >= Config::MAX_TOKENS) {
            return self::BUDGET_EXHAUSTED;
        }
        if ($this->clock->nowMs() - $startedMs > Config::MAX_WALL_CLOCK_MS) {
            return self::WALL_CLOCK_EXCEEDED;
        }

        return null;
    }

    /**
     * True when the breaker should swap PRIMARY for SMALL.
     *
     * One-way: once the run is on the small model, `$model` no longer equals
     * the primary and this stops firing — so the degrade event is recorded
     * exactly once, which is what makes it useful in a trace.
     */
    public function mustDegrade(int $totalTokens, string $model): bool
    {
        return $totalTokens / Config::MAX_TOKENS >= Config::DEGRADE_AT
            && $model === $this->config->primaryModel();
    }
}
