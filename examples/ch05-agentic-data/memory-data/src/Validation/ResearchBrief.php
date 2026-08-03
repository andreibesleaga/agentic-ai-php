<?php

declare(strict_types=1);

namespace AgenticAi\Ch05\MemoryData\Validation;

/**
 * A structured research brief produced by the research agent (§5.3).
 *
 * Only {@see ResearchBriefValidator} constructs one from untrusted input, so
 * holding a `ResearchBrief` *is* the proof that the boundary was crossed
 * safely. It is `readonly` for the same reason: a validated value is a value,
 * not a scratchpad.
 */
final readonly class ResearchBrief
{
    /** @param list<string> $keyPoints */
    public function __construct(
        public string $topic,
        public string $summary,
        public array $keyPoints,
        public BriefClassification $classification,
    ) {
    }
}
