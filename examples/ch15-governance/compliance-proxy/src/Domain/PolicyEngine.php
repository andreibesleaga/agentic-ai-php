<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Domain;

/**
 * Port for the policy-as-code gate: given a verified identity and a request,
 * say whether the rules allow it and, if not, exactly why.
 *
 * This is the *domain service* of the example — the one place that turns "who
 * is calling" plus "what they asked for" into a governance decision.
 */
interface PolicyEngine
{
    public function evaluate(JwtClaims $claims, ChatCompletionRequest $request): PolicyResult;

    /** The most tokens this caller's role may ask for, or `null` when no role matches. */
    public function tokenCeiling(JwtClaims $claims): ?int;
}
