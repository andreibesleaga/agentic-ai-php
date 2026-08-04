<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Application;

use AgenticAi\Ch15\ComplianceProxy\Domain\AuditLogger;

/**
 * The two collaborators that are not gates: the audit sink every branch writes
 * to, and the master switch that `policies.yml` sets for the firewall.
 *
 * The TypeScript original passes all five of the pipeline's dependencies in one
 * `RequestPipelineDeps` object; splitting it this way keeps the three *gates*
 * as first-class constructor arguments — which is what a reader should see
 * first — while staying inside the four-parameter budget.
 */
final readonly class PipelineDependencies
{
    public function __construct(
        public AuditLogger $auditLogger,
        public bool $contentSafetyEnabled,
    ) {
    }
}
