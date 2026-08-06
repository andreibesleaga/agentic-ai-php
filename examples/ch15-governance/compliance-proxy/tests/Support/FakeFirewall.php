<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch15\ComplianceProxy\Support;

use AgenticAi\Ch15\ComplianceProxy\Domain\ChatCompletionRequest;
use AgenticAi\Ch15\ComplianceProxy\Domain\FirewallVerdict;
use AgenticAi\Ch15\ComplianceProxy\Domain\SemanticFirewall;

/** Returns the verdict a test chose, and records that it was consulted. */
final class FakeFirewall implements SemanticFirewall
{
    public function __construct(
        private readonly FirewallVerdict $verdict,
        private readonly ?CallLog $log = null,
    ) {
    }

    public function evaluate(ChatCompletionRequest $request): FirewallVerdict
    {
        unset($request);
        $this->log?->record('firewall');

        return $this->verdict;
    }
}
