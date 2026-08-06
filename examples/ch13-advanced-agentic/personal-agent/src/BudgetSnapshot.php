<?php

declare(strict_types=1);

namespace AgenticAi\Ch13\PersonalAgent;

/**
 * What the budget has spent so far. Recorded on every `llm.call` span, so a
 * trace shows how close a run came to each cap without the reader having to
 * count turns.
 */
final readonly class BudgetSnapshot
{
    public function __construct(
        public int $tokensUsed,
        public int $iterationsUsed,
        public float $msRemaining,
    ) {
    }
}
