<?php

declare(strict_types=1);

namespace AgenticAi\Ch16\HybridAgent;

/**
 * One planner turn: what it cost, and what it said.
 *
 * `$tokensUsed` is what the provider reported for this call, or the offline
 * planner's deterministic estimate. It is what the orchestrator's budget meter
 * counts, so it has to be reproducible when no provider is involved.
 *
 * `$candidate` is deliberately `mixed`: it is whatever came back from
 * `json_decode`, unvalidated by design. Validating it is the orchestrator's job
 * ({@see Plan::safeParse()}), and keeping the two apart is what makes the "the
 * model returned garbage" path testable.
 */
final readonly class PlanProposal
{
    public function __construct(
        public int $tokensUsed,
        public mixed $candidate,
    ) {
    }
}
