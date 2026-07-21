<?php

declare(strict_types=1);

namespace AgenticAi\Ch10\ArchetypeArena;

/**
 * Token accounting for one LLM call. Mirrors TS `Usage` (llm.ts).
 */
final class Usage
{
    public function __construct(
        public readonly int $promptTokens,
        public readonly int $completionTokens,
    ) {
    }

    /** Sum two usages — used by Agent::ask() to fold the retry's usage into the total. */
    public function plus(Usage $other): Usage
    {
        return new self(
            $this->promptTokens + $other->promptTokens,
            $this->completionTokens + $other->completionTokens,
        );
    }
}
