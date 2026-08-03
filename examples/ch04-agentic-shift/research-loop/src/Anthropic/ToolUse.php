<?php

declare(strict_types=1);

namespace AgenticAi\Ch04\ResearchLoop\Anthropic;

/**
 * One `tool_use` block the model emitted: which tool, with what arguments, and
 * the id the matching `tool_result` must quote back.
 */
final readonly class ToolUse
{
    /** @param array<string, mixed> $input raw arguments — still unvalidated */
    public function __construct(
        public string $id,
        public string $name,
        public array $input,
    ) {
    }
}
