<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Application;

use AgenticAi\Ch15\ComplianceProxy\Domain\AuditInput;
use AgenticAi\Ch15\ComplianceProxy\Domain\AuditOutcome;
use AgenticAi\Ch15\ComplianceProxy\Domain\ChatCompletionRequest;
use AgenticAi\Ch15\ComplianceProxy\Domain\CircuitBreaker;
use AgenticAi\Ch15\ComplianceProxy\Domain\JwtClaims;
use AgenticAi\Ch15\ComplianceProxy\Domain\PipelineResult;
use AgenticAi\Ch15\ComplianceProxy\Domain\PolicyEngine;
use AgenticAi\Ch15\ComplianceProxy\Domain\PolicyViolation;
use AgenticAi\Ch15\ComplianceProxy\Domain\SemanticFirewall;

/**
 * The compliance guard chain.
 *
 * Order is the whole design: **circuit breaker → semantic firewall → policy
 * engine → forward**. Each gate short-circuits, so a tripped breaker costs one
 * comparison and never runs a regex, and an injection attempt never reaches the
 * policy engine. An audit record is written for *every* request, allowed or
 * blocked — that is what makes the log evidence rather than a debug aid, and
 * splitting "decide" from "record" below is what guarantees no future branch can
 * return without one.
 *
 * Nothing here touches HTTP, the filesystem or the clock: it is handed four
 * ports and returns a decision. That is why the whole chain is unit-testable
 * with no server, no sockets and no temp files.
 */
final readonly class RequestPipeline
{
    private const string CIRCUIT_OPEN_REASON = 'Circuit breaker is open — upstream temporarily unavailable';
    private const string FIREWALL_FALLBACK_VIOLATION = 'Prompt injection detected';

    public function __construct(
        private SemanticFirewall $firewall,
        private CircuitBreaker $circuitBreaker,
        private PolicyEngine $policyEngine,
        private PipelineDependencies $dependencies,
    ) {
    }

    public function process(JwtClaims $claims, ChatCompletionRequest $body, string $rawBody): PipelineResult
    {
        $result = $this->decide($claims, $body);
        $this->record($claims, $body, $rawBody, $result);

        return $result;
    }

    private function decide(JwtClaims $claims, ChatCompletionRequest $body): PipelineResult
    {
        // 1. Circuit breaker — short-circuit before any evaluation.
        if ($this->circuitBreaker->state()->isOpen()) {
            return PipelineResult::blocked(503, self::CIRCUIT_OPEN_REASON, []);
        }

        // 2. Semantic firewall — prompt injection and blocked-pattern detection.
        if ($this->dependencies->contentSafetyEnabled) {
            $verdict = $this->firewall->evaluate($body);
            if (!$verdict->allowed) {
                $reason = $verdict->reason;
                $violation = new PolicyViolation($reason ?? self::FIREWALL_FALLBACK_VIOLATION);

                return PipelineResult::blocked(403, $reason, [$violation]);
            }
        }

        // 3. Policy engine — YAML rule evaluation.
        $policyResult = $this->policyEngine->evaluate($claims, $body);
        if (!$policyResult->allowed) {
            $joined = implode('; ', PolicyViolation::messages($policyResult->violations));

            return PipelineResult::blocked(403, "Policy violation: {$joined}", $policyResult->violations);
        }

        // 4. Every guard passed — the request may be forwarded.
        return PipelineResult::forwarded();
    }

    private function record(
        JwtClaims $claims,
        ChatCompletionRequest $body,
        string $rawBody,
        PipelineResult $result,
    ): void {
        $outcome = $result->isBlocked()
            ? AuditOutcome::blocked($result->reason, $result->violations)
            : AuditOutcome::forwarded();
        $tokenCount = $result->isBlocked() ? null : $body->maxTokens;

        $this->dependencies->auditLogger->log(
            new AuditInput($claims->subject, $body->model, $outcome, $tokenCount),
            $rawBody,
        );
    }
}
