<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Domain\Policy;

/** The sections that judge an individual request: PII rules and content safety. */
final readonly class PolicyGuards
{
    public function __construct(
        public PiiPolicy $pii,
        public ContentSafetyPolicy $contentSafety,
    ) {
    }
}
