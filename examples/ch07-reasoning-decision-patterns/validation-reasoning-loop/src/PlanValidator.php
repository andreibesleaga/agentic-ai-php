<?php

declare(strict_types=1);

namespace AgenticAi\Ch07\ValidationReasoningLoop;

/**
 * Gate 2 — the constraint validator (Soft Symbolic Control, §7.6.2). The
 * TypeScript original's `validate()`.
 *
 * Three symbolic rules, checked step by step, in order. Returns null when the
 * plan passes and a {@see Rejection} naming the offending step when it does not.
 * This is the System-2 half of the loop: it does not ask a model whether the
 * plan is sensible, it checks it against rules that cannot be talked out of.
 */
final readonly class PlanValidator
{
    /** @param array<string,true> $recent signatures of calls already made this run */
    public function validate(Plan $plan, array $recent): ?Rejection
    {
        $executeSteps = 0;

        foreach ($plan->steps as $step) {
            // Reachable only from a hand-built plan: PlanParser rejects an empty
            // evidence array as `schema-invalid` first. The rule stays here
            // because the manuscript lists it, and because a caller that skips
            // the schema gate still gets checked.
            if ($step->evidence === []) {
                return new Rejection(RejectionReason::MissingEvidence, $step->id);
            }
            if (isset($recent[$step->signature()])) {
                return new Rejection(RejectionReason::RedundantToolCall, $step->id);
            }
            if ($step->tool === 'execute' && ++$executeSteps > 1) {
                return new Rejection(RejectionReason::MutualExclusionViolated, $step->id);
            }
        }

        return null;
    }
}
