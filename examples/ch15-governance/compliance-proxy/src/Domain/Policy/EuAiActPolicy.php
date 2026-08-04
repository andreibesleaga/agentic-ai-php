<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Domain\Policy;

/**
 * The `eu_ai_act:` section.
 *
 * `logRetentionDays` is declared by the policy and honoured by whatever rotates
 * the audit file; the proxy itself never deletes a record, which is the point of
 * an append-only log.
 */
final readonly class EuAiActPolicy
{
    public function __construct(
        public bool $transparencyHeaders,
        public int $logRetentionDays,
    ) {
    }
}
