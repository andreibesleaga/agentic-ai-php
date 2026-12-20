<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch15\ComplianceProxy\Support;

use AgenticAi\Ch15\ComplianceProxy\Domain\ChatCompletionRequest;
use AgenticAi\Ch15\ComplianceProxy\Domain\JwtClaims;
use AgenticAi\Ch15\ComplianceProxy\Domain\PolicyEngine;
use AgenticAi\Ch15\ComplianceProxy\Domain\PolicyResult;

/** Returns the policy verdict a test chose, and records that it was consulted. */
final readonly class FakePolicyEngine implements PolicyEngine
{
    public function __construct(
        private PolicyResult $result,
        private ?CallLog $log = null,
        private ?int $ceiling = null,
    ) {
    }

    public function evaluate(JwtClaims $claims, ChatCompletionRequest $request): PolicyResult
    {
        unset($claims, $request);
        $this->log?->record('policy');

        return $this->result;
    }

    public function tokenCeiling(JwtClaims $claims): ?int
    {
        unset($claims);
        $this->log?->record('ceiling');

        return $this->ceiling;
    }
}
