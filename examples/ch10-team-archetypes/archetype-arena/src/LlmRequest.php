<?php

declare(strict_types=1);

namespace AgenticAi\Ch10\ArchetypeArena;

/**
 * One request to the LLM seam. Mirrors TS `LlmRequest` (llm.ts).
 */
final readonly class LlmRequest
{
    public function __construct(
        public string $system,
        public string $user,
        public ?string $model = null,
        public bool $json = false,
    ) {
    }
}
