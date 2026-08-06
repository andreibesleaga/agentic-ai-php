<?php

declare(strict_types=1);

namespace AgenticAi\Ch13\PersonalAgent\Llm;

/**
 * Our answer to one {@see ToolUseBlock}.
 *
 * `isError` is the whole reason a sandbox refusal is safe: the refusal text
 * goes back to the model as an ordinary turn it can read and apologise for,
 * rather than as an exception that ends the run — and it carries the reason,
 * never the bytes the sandbox declined to hand over.
 */
final readonly class ToolResultBlock implements ContentBlock
{
    public function __construct(
        public string $toolUseId,
        public string $content,
        public bool $isError = false,
    ) {
    }

    public function type(): string
    {
        return 'tool_result';
    }
}
