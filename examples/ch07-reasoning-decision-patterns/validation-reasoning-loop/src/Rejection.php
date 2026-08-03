<?php

declare(strict_types=1);

namespace AgenticAi\Ch07\ValidationReasoningLoop;

/**
 * A refusal, with the step that caused it when one step is to blame.
 *
 * This is what travels back to the proposer as `prior` on the next attempt —
 * the loop does not merely reject, it says why, which is the difference between
 * a retry and a correction.
 */
final readonly class Rejection
{
    public function __construct(
        public RejectionReason $reason,
        public ?string $offendingStepId = null,
    ) {
    }
}
