<?php

declare(strict_types=1);

namespace AgenticAi\Ch05\MemoryData\Validation;

/**
 * The agent's judgement *about* a brief: which domain it belongs to, how much
 * it trusts itself, and what to read next.
 *
 * The TypeScript schema keeps these flat on the brief; grouping them keeps
 * {@see ResearchBrief} within this repo's four-parameter limit, and the three
 * fields do genuinely travel together — they are the metadata a router or a
 * memory-importance heuristic reads without touching the prose.
 */
final readonly class BriefClassification
{
    /** @param list<string> $relatedTopics */
    public function __construct(
        public Category $category,
        public float $confidenceScore,
        public array $relatedTopics = [],
    ) {
    }
}
