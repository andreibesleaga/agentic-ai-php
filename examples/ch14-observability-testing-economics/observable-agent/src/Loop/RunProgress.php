<?php

declare(strict_types=1);

namespace AgenticAi\Ch14\ObservableAgent\Loop;

/**
 * How far a run got: iterations completed and tokens spent.
 *
 * The two travel together everywhere — into every `Result`, into every
 * guardrail decision, into the final JSON — so they are one value rather than
 * two parameters threaded through five signatures.
 */
final readonly class RunProgress
{
    public function __construct(
        public int $iterations,
        public int $totalTokens,
    ) {
    }
}
