<?php

declare(strict_types=1);

namespace AgenticAi\Ch16\HybridAgent;

/**
 * The collaborators and the caps for one run — the manuscript's `ctx`.
 *
 * Everything the loop touches arrives through here, so {@see HybridOrchestrator}
 * is pure control flow and the tests need no mocking framework: they build three
 * fakes and hand them over.
 */
final readonly class HybridContext
{
    public function __construct(
        public Planner $planner,
        public AgentSandbox $sandbox,
        public McpToolCaller $mcp,
        public RunLimits $limits = new RunLimits(),
    ) {
    }
}
