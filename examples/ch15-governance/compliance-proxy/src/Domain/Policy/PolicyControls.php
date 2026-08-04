<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Domain\Policy;

/**
 * The sections that constrain the *deployment* rather than an individual
 * request: transparency and retention obligations, encryption posture, and the
 * declared rate budget.
 */
final readonly class PolicyControls
{
    public function __construct(
        public EuAiActPolicy $euAiAct,
        public RateLimitPolicy $rateLimit,
        public ?EncryptionPolicy $encryption = null,
    ) {
    }
}
