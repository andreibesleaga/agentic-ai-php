<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Infrastructure\Config;

/**
 * The secret that verifies agent tokens, plus the two attestations the operator
 * signs with an environment variable.
 *
 * Some controls genuinely cannot be checked from inside the process — whether
 * the audit disk is encrypted, whether ingress is really HTTPS — so the policy
 * asks for an attestation instead, and `policies.yml` decides whether a missing
 * one is a warning or a refusal to start.
 */
final readonly class SecurityPosture
{
    public function __construct(
        public string $jwtSecret,
        public TlsSettings $tls,
        public bool $auditLogEncryptedAtRest,
    ) {
    }
}
