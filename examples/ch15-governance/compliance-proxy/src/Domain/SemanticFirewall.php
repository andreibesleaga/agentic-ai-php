<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Domain;

/** Port for the content gate that runs before any policy rule (OWASP LLM01). */
interface SemanticFirewall
{
    public function evaluate(ChatCompletionRequest $request): FirewallVerdict;
}
