<?php

declare(strict_types=1);

namespace AgenticAi\Ch01\EnterpriseRiskAuditor;

/**
 * The ONE seam between the analysis stage and a model.
 *
 * Two implementations sit behind it — {@see OpenAiLlm} for a real
 * `chat/completions` call and {@see TemplateLlm} for a deterministic paragraph
 * — and {@see AuditFactory::llm()} picks between them on `OPENAI_API_KEY`. The
 * live implementation also falls back to the template when the provider throws,
 * so an outage degrades the audit instead of killing it.
 */
interface RiskLlm
{
    /**
     * @param list<string> $complianceGaps
     */
    public function summarize(array $complianceGaps, ?string $breachNews): string;

    /** true = talking to a real provider; false = deterministic template. */
    public function isLive(): bool;
}
