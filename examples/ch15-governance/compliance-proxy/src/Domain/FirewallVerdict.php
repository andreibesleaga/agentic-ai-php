<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Domain;

/** The semantic firewall's answer: pass, or refuse with an explainable reason. */
final readonly class FirewallVerdict
{
    private function __construct(
        public bool $allowed,
        public ?string $reason = null,
    ) {
    }

    public static function allow(): self
    {
        return new self(true);
    }

    public static function block(string $reason): self
    {
        return new self(false, $reason);
    }
}
