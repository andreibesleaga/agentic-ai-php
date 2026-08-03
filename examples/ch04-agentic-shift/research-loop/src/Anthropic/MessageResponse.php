<?php

declare(strict_types=1);

namespace AgenticAi\Ch04\ResearchLoop\Anthropic;

/**
 * One assistant turn: its content blocks plus the `stop_reason` that explains
 * why generation ended (`end_turn`, `tool_use`, `max_tokens`, …).
 */
final readonly class MessageResponse
{
    public function __construct(
        public ContentBlocks $content,
        public ?string $stopReason = null,
    ) {
    }

    /** True when the model stopped in order to call a tool. */
    public function isToolUse(): bool
    {
        return $this->stopReason === 'tool_use';
    }
}
