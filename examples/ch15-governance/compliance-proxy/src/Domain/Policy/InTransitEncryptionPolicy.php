<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Domain\Policy;

/** The `encryption.in_transit:` controls — upstream TLS and ingress TLS. */
final readonly class InTransitEncryptionPolicy
{
    public function __construct(
        public EnforcementAction $action,
        public bool $requireTlsUpstream,
        public bool $requireTlsForAgentConnections,
        public bool $allowInsecureLoopback,
    ) {
    }
}
