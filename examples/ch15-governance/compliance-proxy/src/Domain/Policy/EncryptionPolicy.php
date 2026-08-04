<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Domain\Policy;

/** The whole `encryption:` section. Optional — an older policy file omits it. */
final readonly class EncryptionPolicy
{
    public function __construct(
        public InTransitEncryptionPolicy $inTransit,
        public AtRestEncryptionPolicy $atRest,
    ) {
    }
}
