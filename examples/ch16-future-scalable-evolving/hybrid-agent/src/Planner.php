<?php

declare(strict_types=1);

namespace AgenticAi\Ch16\HybridAgent;

/**
 * Ch16 §16.7.4 — `ctx.llm.propose(goal, prior)`, the one LLM touchpoint.
 *
 * Named `Planner` rather than `LlmClient` because that is what the collaborator
 * *is*: the offline implementation is a planner and never touches a provider,
 * and the orchestrator genuinely cannot tell the two apart. That is the §7.1
 * offline-fallback seam — no key means a deterministic plan, not a disabled
 * feature.
 */
interface Planner
{
    /**
     * Propose the next plan for `$goal`, given everything tried so far.
     *
     * @param list<array<string, mixed>> $prior the trace, empty on the first turn
     */
    public function propose(string $goal, array $prior): PlanProposal;

    /** True when a real provider is behind this planner; false offline. */
    public function isLive(): bool;
}
