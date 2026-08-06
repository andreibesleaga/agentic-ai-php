<?php

declare(strict_types=1);

namespace AgenticAi\Ch13\PersonalAgent\Llm;

use AgenticAi\Ch13\PersonalAgent\Usage;

/** One assistant turn as this example sees it: blocks, why it stopped, what it cost. */
final readonly class LlmCallResult
{
    public const string STOP_END_TURN = 'end_turn';

    public const string STOP_TOOL_USE = 'tool_use';

    /** @param list<ContentBlock> $content */
    public function __construct(
        public array $content,
        public string $stopReason,
        public Usage $usage = new Usage(),
    ) {
    }

    /**
     * Every `tool_use` block in the turn. A real model may emit several at once
     * (parallel tool calls), so this is always a list.
     *
     * @return list<ToolUseBlock>
     */
    public function toolUses(): array
    {
        return array_values(array_filter(
            $this->content,
            static fn (ContentBlock $block): bool => $block instanceof ToolUseBlock,
        ));
    }

    /** The joined text blocks — the model's answer, once it stops calling tools. */
    public function text(): string
    {
        $parts = [];
        foreach ($this->content as $block) {
            if ($block instanceof TextBlock) {
                $parts[] = $block->text;
            }
        }

        return trim(implode("\n", $parts));
    }
}
