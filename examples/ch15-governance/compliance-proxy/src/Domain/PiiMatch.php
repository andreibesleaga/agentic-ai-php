<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Domain;

/** One PII hit: which pattern fired, and the text it matched. */
final readonly class PiiMatch
{
    public function __construct(
        public string $type,
        public string $value,
    ) {
    }
}
