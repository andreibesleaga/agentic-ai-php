<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Application;

use AgenticAi\Ch15\ComplianceProxy\Domain\CappedRequest;
use AgenticAi\Ch15\ComplianceProxy\Domain\ChatCompletionRequest;
use AgenticAi\Ch15\ComplianceProxy\Domain\JwtClaims;
use AgenticAi\Ch15\ComplianceProxy\Domain\PolicyEngine;

/**
 * A request that names no `max_tokens` gets its role's limit, so the limit
 * always applies. The pipeline asks only after every guard has passed.
 */
final class RoleTokenCap
{
    public static function apply(
        PolicyEngine $policyEngine,
        JwtClaims $claims,
        ChatCompletionRequest $body,
        string $rawBody,
    ): ?CappedRequest {
        $ceiling = $body->maxTokens === null ? $policyEngine->tokenCeiling($claims) : null;

        return $ceiling === null ? null : new CappedRequest(MaxTokensText::add($rawBody, $ceiling), $ceiling);
    }
}
