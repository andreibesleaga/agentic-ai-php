<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Domain;

/**
 * The half of an audit record a caller supplies.
 *
 * The logger fills in the other half — id, timestamp and the three hashes.
 * That split is the point: a caller cannot forge a chain link, because it never
 * gets to write one.
 */
final readonly class AuditInput
{
    public function __construct(
        public string $agentId,
        public string $model,
        public AuditOutcome $outcome,
        public ?int $tokenCount = null,
    ) {
    }
}
