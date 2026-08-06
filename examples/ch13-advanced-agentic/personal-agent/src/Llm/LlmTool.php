<?php

declare(strict_types=1);

namespace AgenticAi\Ch13\PersonalAgent\Llm;

/**
 * A tool offered to the model. `inputSchema` is JSON Schema exactly as sent —
 * the literal the book prints, kept verbatim rather than generated, so the
 * page and the wire agree.
 */
final readonly class LlmTool
{
    /** @param array<string, mixed> $inputSchema */
    public function __construct(
        public string $name,
        public string $description,
        public array $inputSchema,
    ) {
    }
}
