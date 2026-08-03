<?php

declare(strict_types=1);

namespace AgenticAi\Ch05\MemoryData\Llm;

use AgenticAi\Ch05\MemoryData\Validation\ResearchBrief;

/**
 * What `generateObject` returns in the TypeScript original — the validated
 * object plus token usage — with an explicit `live` flag added so the demo
 * banner and the tests can tell which lane produced it.
 */
final readonly class GeneratedBrief
{
    public function __construct(
        public ResearchBrief $brief,
        public int $totalTokens,
        public bool $live,
    ) {
    }
}
