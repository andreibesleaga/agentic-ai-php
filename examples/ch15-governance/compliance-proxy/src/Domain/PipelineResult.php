<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Domain;

/**
 * What the guard chain decided, and the status the adapter should answer with.
 *
 * The TypeScript type also declares an `upstreamResponse` field that nothing
 * ever sets or reads; it is dropped here, as it was in the Python port.
 */
final readonly class PipelineResult
{
    /** @param list<PolicyViolation> $violations */
    private function __construct(
        public AuditAction $action,
        public int $statusCode,
        public array $violations,
        public ?string $reason = null,
    ) {
    }

    public static function forwarded(): self
    {
        return new self(AuditAction::Forwarded, 200, []);
    }

    /** @param list<PolicyViolation> $violations */
    public static function blocked(int $statusCode, ?string $reason, array $violations): self
    {
        return new self(AuditAction::Blocked, $statusCode, $violations, $reason);
    }

    public function isBlocked(): bool
    {
        return $this->action === AuditAction::Blocked;
    }
}
