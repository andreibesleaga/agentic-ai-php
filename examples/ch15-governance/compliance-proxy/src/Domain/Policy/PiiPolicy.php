<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Domain\Policy;

use AgenticAi\Ch15\ComplianceProxy\Domain\NamedPattern;

/**
 * The `pii:` section.
 *
 * The patterns live in the policy file, not in code, so adding a
 * passport-number rule is a policy edit and a restart — not a release.
 */
final readonly class PiiPolicy
{
    /** @param list<NamedPattern> $patterns */
    public function __construct(
        public PiiAction $action,
        public array $patterns,
    ) {
    }

    public function blocks(): bool
    {
        return $this->action === PiiAction::Block;
    }
}
