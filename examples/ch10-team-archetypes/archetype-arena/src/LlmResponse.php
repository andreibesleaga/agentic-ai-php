<?php

declare(strict_types=1);

namespace AgenticAi\Ch10\ArchetypeArena;

/**
 * One response from the LLM seam. Mirrors TS `LlmResponse` (llm.ts).
 */
final class LlmResponse
{
    public function __construct(
        public readonly string $text,
        public readonly Usage $usage,
    ) {
    }
}
