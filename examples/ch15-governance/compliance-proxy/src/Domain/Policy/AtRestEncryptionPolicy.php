<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Domain\Policy;

/** The `encryption.at_rest:` control — is the audit log on encrypted storage? */
final readonly class AtRestEncryptionPolicy
{
    public function __construct(
        public EnforcementAction $action,
        public bool $requireEncryptedAuditLogs,
    ) {
    }
}
