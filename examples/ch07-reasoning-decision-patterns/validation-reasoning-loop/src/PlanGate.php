<?php

declare(strict_types=1);

namespace AgenticAi\Ch07\ValidationReasoningLoop;

/**
 * The three gates a candidate must clear before any tool fires, in order:
 * schema → symbolic constraints → meta-cognitive score.
 *
 * The TypeScript original inlines all three inside `runReasoningLoop`. Pulling
 * them into one collaborator keeps the loop itself down to its actual shape —
 * propose, admit, execute, reflect — and makes "no tool fires until a plan has
 * cleared every gate" a property of one readable method rather than of a
 * sequence of `continue` statements.
 */
final readonly class PlanGate
{
    public function __construct(
        private LoopSettings $settings,
        private PlanParser $parser = new PlanParser(),
        private PlanValidator $validator = new PlanValidator(),
        private PlanScorer $scorer = new PlanScorer(),
    ) {
    }

    /**
     * @param  mixed              $candidate whatever the proposer returned
     * @param  array<string,true> $recent    signatures of calls already made this run
     * @return Plan|Rejection     the admitted plan, or why it was refused
     */
    public function admit(mixed $candidate, array $recent): Plan|Rejection
    {
        $plan = $this->parser->tryParse($candidate);
        if ($plan === null) {
            // No step id: the candidate was not a plan, so there is no step to
            // point at. Mirrors the TypeScript original, which sets
            // `{ reason: "schema-invalid" }` and nothing else.
            return new Rejection(RejectionReason::SchemaInvalid);
        }

        $rejection = $this->validator->validate($plan, $recent);
        if ($rejection !== null) {
            return $rejection;
        }

        if ($this->scorer->score($plan, $this->settings->required) < $this->settings->scoreThreshold) {
            return new Rejection(RejectionReason::MetaCognitiveScoreTooLow);
        }

        return $plan;
    }
}
