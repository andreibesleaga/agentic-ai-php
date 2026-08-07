<?php

declare(strict_types=1);

namespace AgenticAi\Ch01\EnterpriseRiskAuditor;

/**
 * The audit stages (port of `lib/agent/nodes.ts`).
 *
 * Every node has the same contract: read the shared state, do one job, return
 * **only its delta** — never the whole state, and never the accumulated message
 * history. The `messages` channel concatenates, so a node returning
 * `[...$state->messages, $mine]` would duplicate the transcript quadratically.
 * The TypeScript suite locks that down with "returns exactly one delta message"
 * tests; so does this port, for every node.
 *
 * Where the TypeScript imports its services as modules and the tests mock the
 * module registry, this class takes them as constructor arguments. Same seams,
 * no patching.
 *
 * @phpstan-import-type StateFields from VendorRiskState
 */
final readonly class Nodes
{
    public const string RESEARCH = 'research';

    public const string COMPLIANCE = 'compliance';

    public const string ANALYZE = 'analyze';

    public const string APPROVAL_GATE = 'approval_gate';

    /** Used when the model's answer contains no integer at all. */
    public const int DEFAULT_SCORE = 50;

    public const int MIN_SCORE = 0;

    public const int MAX_SCORE = 100;

    /** The first 1–3 digit integer in the prose is the score — the TS regex. */
    private const string SCORE_PATTERN = '/\b([0-9]{1,3})\b/';

    public function __construct(
        private Auditor $auditor,
        private ComplianceCheck $complianceCheck,
        private RiskLlm $llm,
    ) {
    }

    /**
     * The pipeline in execution order — the equivalent of the TypeScript's
     * `.addNode(...).addEdge(...)` chain, minus the framework.
     *
     * @return array<string, callable(VendorRiskState): StateFields>
     */
    public function pipeline(): array
    {
        return [
            self::RESEARCH => $this->research(...),
            self::COMPLIANCE => $this->compliance(...),
            self::ANALYZE => $this->analysis(...),
            self::APPROVAL_GATE => $this->approvalGate(...),
        ];
    }

    /**
     * Node 1 — Firecrawl fetches the vendor's `/security` page; Tavily searches
     * for breach coverage.
     *
     * @return StateFields
     */
    public function research(VendorRiskState $state): array
    {
        $data = $this->auditor->gatherIntelligence($state->vendorUrl);
        $vendorName = rtrim(preg_replace('#^https?://#i', '', $state->vendorUrl) ?? $state->vendorUrl, '/');

        return [
            'securityData' => $data->docs,
            'breachNews' => $data->news,
            'vendorName' => $vendorName,
            'status' => Status::RagCheck,
            'messages' => [new Message("Collected security artifacts for {$vendorName}.")],
        ];
    }

    /**
     * Node 2 — compliance RAG: checks the fetched docs against internal policy.
     * Missing docs are read as empty docs; nothing proven is nothing passed.
     *
     * @return StateFields
     */
    public function compliance(VendorRiskState $state): array
    {
        $gaps = $this->complianceCheck->run($state->securityData ?? '');

        return [
            'complianceGaps' => $gaps,
            'status' => Status::Analyzing,
            'messages' => [new Message(sprintf('Identified %d policy deviation(s).', count($gaps)))],
        ];
    }

    /**
     * Node 3 — the LLM scores the vendor 0–100 and justifies it. Reading a
     * number out of free prose is fragile by construction, and Chapter 1 says
     * so; Chapter 3 replaces it with a structured-output boundary.
     *
     * @return StateFields
     */
    public function analysis(VendorRiskState $state): array
    {
        $text = $this->llm->summarize($state->complianceGaps, $state->breachNews);

        return [
            'riskScore' => $this->scoreFrom($text),
            'status' => Status::Complete,
            'messages' => [new Message($text)],
        ];
    }

    /**
     * Node 4 — posts the score and halts. This node only announces the verdict;
     * the halt itself is the graph interrupt. Nothing is written
     * anywhere until a human decides, and that is the whole human-in-the-loop
     * mechanism — the difference between a real gate and an `if`.
     *
     * @return StateFields
     */
    public function approvalGate(VendorRiskState $state): array
    {
        return [
            'status' => Status::AwaitingApproval,
            'messages' => [new Message(sprintf(
                'Audit complete. Risk Score: %d/100. Awaiting CISO approval to finalize report.',
                $state->riskScore,
            ))],
        ];
    }

    private function scoreFrom(string $text): int
    {
        if (preg_match(self::SCORE_PATTERN, $text, $matches) !== 1) {
            return self::DEFAULT_SCORE;
        }

        return min(self::MAX_SCORE, max(self::MIN_SCORE, (int) $matches[1]));
    }
}
