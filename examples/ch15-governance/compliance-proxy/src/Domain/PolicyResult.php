<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Domain;

/** The outcome of evaluating one request against the policy file. */
final readonly class PolicyResult
{
    /** @param list<PolicyViolation> $violations */
    private function __construct(
        public bool $allowed,
        public array $violations,
    ) {
    }

    public static function allowed(): self
    {
        return new self(true, []);
    }

    /**
     * @param list<PolicyViolation> $violations
     */
    public static function from(array $violations): self
    {
        return new self($violations === [], $violations);
    }
}
