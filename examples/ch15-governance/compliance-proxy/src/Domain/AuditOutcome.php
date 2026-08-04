<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Domain;

/**
 * What happened to a request and why — the evidence half of an audit record.
 *
 * Grouping the three fields keeps every constructor in this example inside the
 * four-parameter budget the repository's PHPMD ruleset enforces, and it makes
 * the two legal shapes explicit through the named constructors: a forwarded
 * request has no reason and no violations; a blocked one always has both.
 */
final readonly class AuditOutcome
{
    /** @param list<PolicyViolation> $violations */
    private function __construct(
        public AuditAction $action,
        public ?string $reason,
        public array $violations,
    ) {
    }

    public static function forwarded(): self
    {
        return new self(AuditAction::Forwarded, null, []);
    }

    /** @param list<PolicyViolation> $violations */
    public static function blocked(?string $reason, array $violations): self
    {
        return new self(AuditAction::Blocked, $reason, $violations);
    }
}
