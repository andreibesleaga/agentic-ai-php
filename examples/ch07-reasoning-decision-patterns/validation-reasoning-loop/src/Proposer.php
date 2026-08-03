<?php

declare(strict_types=1);

namespace AgenticAi\Ch07\ValidationReasoningLoop;

/**
 * System-1 hypothesis generation: given a goal (and, after a refusal, the
 * reason for it), produce a candidate plan.
 *
 * The return type is deliberately `mixed`. A proposer is allowed to return
 * rubbish — that is the entire reason the schema gate exists — so promising a
 * `Plan` here would be a lie that moves the failure somewhere less useful.
 */
interface Proposer
{
    public function propose(string $goal, ?Rejection $prior): mixed;
}
