<?php

declare(strict_types=1);

namespace AgenticAi\Ch05\MemoryData\Validation;

/**
 * One field of a contract, described as data rather than as code.
 *
 * This is what makes the declarative lane declarative: the same rule list is
 * walked by {@see RuleChecker} to *validate* a payload and read by
 * {@see ResearchBriefValidator::jsonSchema()} to *constrain* the model that
 * produces it. That double duty is exactly zod's role in the TypeScript
 * original — one description, used at both ends of the boundary, so the two
 * can never drift apart.
 */
final readonly class Rule
{
    /** @param list<string> $allowed permitted values for {@see RuleType::Enum} */
    public function __construct(
        public string $field,
        public RuleType $type,
        public ?Bounds $bounds = null,
        public array $allowed = [],
    ) {
    }
}
