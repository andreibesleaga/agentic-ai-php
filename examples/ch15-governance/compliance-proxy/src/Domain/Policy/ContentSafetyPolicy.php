<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Domain\Policy;

use AgenticAi\Ch15\ComplianceProxy\Domain\NamedPattern;

/**
 * The `content_safety:` section: the master switch for the semantic firewall
 * plus the two families of named security pattern it enforces.
 */
final readonly class ContentSafetyPolicy
{
    /**
     * @param list<NamedPattern> $blockedCommandPatterns
     * @param list<NamedPattern> $blockedAttackPatterns
     */
    public function __construct(
        public bool $promptInjection,
        public array $blockedCommandPatterns = [],
        public array $blockedAttackPatterns = [],
    ) {
    }

    /**
     * Command patterns followed by attack patterns, in file order.
     *
     * @return list<NamedPattern>
     */
    public function securityPatterns(): array
    {
        return [...$this->blockedCommandPatterns, ...$this->blockedAttackPatterns];
    }
}
