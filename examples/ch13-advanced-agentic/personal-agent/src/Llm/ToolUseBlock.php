<?php

declare(strict_types=1);

namespace AgenticAi\Ch13\PersonalAgent\Llm;

/**
 * The model asking for a tool: which one, with what arguments, and the id the
 * matching {@see ToolResultBlock} must quote back.
 */
final readonly class ToolUseBlock implements ContentBlock
{
    /** @param array<string, mixed> $input raw arguments — still unvalidated */
    public function __construct(
        public string $id,
        public string $name,
        public array $input,
    ) {
    }

    public function type(): string
    {
        return 'tool_use';
    }

    /**
     * One string argument, or `''` when the model sent something else.
     *
     * The model's arguments are validated by the server's published schema on
     * the far side of the protocol; on this side they are `mixed` until proven
     * otherwise, and a wrong type is a bad tool call rather than a crash.
     */
    public function stringArgument(string $name): string
    {
        $value = $this->input[$name] ?? null;

        return is_string($value) ? $value : '';
    }
}
