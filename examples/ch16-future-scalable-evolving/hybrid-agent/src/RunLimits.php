<?php

declare(strict_types=1);

namespace AgenticAi\Ch16\HybridAgent;

/**
 * The two hard caps from PRD §16.7.1 acceptance (c).
 *
 * They are a value object rather than two loose ints because they always travel
 * together and because the loop's only two failure modes are named after them
 * ({@see ExhaustionReason}). Defaults are tuned for an educational demo; tests
 * override them by constructing a {@see HybridContext} directly.
 */
final readonly class RunLimits
{
    public const int DEFAULT_TOKEN_BUDGET = 20_000;

    public const int DEFAULT_MAX_ITER = 5;

    public function __construct(
        public int $budgetTokens = self::DEFAULT_TOKEN_BUDGET,
        public int $maxIter = self::DEFAULT_MAX_ITER,
    ) {
    }
}
