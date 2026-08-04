<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Infrastructure;

use AgenticAi\Ch15\ComplianceProxy\Application\PipelineDependencies;
use AgenticAi\Ch15\ComplianceProxy\Application\RequestPipeline;
use AgenticAi\Ch15\ComplianceProxy\Domain\CircuitBreaker;
use AgenticAi\Ch15\ComplianceProxy\Domain\Policy\Policy;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\Policy\YamlPolicyEngine;
use Psr\Clock\ClockInterface;

/**
 * Assembles the guard chain from a policy.
 *
 * The breaker is a *parameter* rather than something built here because the
 * proxy handler needs the same instance: the gate that refuses requests and the
 * call that reports failures must be looking at one window, not two.
 */
final class GuardFactory
{
    public static function pipeline(
        Policy $policy,
        CircuitBreaker $circuitBreaker,
        string $auditLogFile,
        ClockInterface $clock,
    ): RequestPipeline {
        return new RequestPipeline(
            new HeuristicFirewall(DefaultSecurityPatterns::resolve($policy->guards->contentSafety)),
            $circuitBreaker,
            new YamlPolicyEngine($policy),
            new PipelineDependencies(
                new FileAuditLogger($auditLogFile, $clock),
                $policy->guards->contentSafety->promptInjection,
            ),
        );
    }
}
