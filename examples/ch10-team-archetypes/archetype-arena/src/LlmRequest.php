<?php

declare(strict_types=1);

namespace AgenticAi\Ch10\ArchetypeArena;

/**
 * One request to the LLM seam. Mirrors TS `LlmRequest` (llm.ts).
 */
final class LlmRequest
{
    public function __construct(
        public readonly string $system,
        public readonly string $user,
        public readonly ?string $model = null,
        public readonly bool $json = false,
    ) {
    }
}
