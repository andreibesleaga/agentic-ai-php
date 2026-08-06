<?php

declare(strict_types=1);

namespace AgenticAi\Ch13\PersonalAgent\Llm;

use AgenticAi\Ch13\PersonalAgent\Usage;
use Anthropic\Messages\Message;
use Anthropic\Messages\TextBlock as SdkTextBlock;
use Anthropic\Messages\ToolUseBlock as SdkToolUseBlock;

/**
 * Inbound: the SDK's hydrated `Message` → this example's own result type.
 *
 * The SDK hands back blocks already typed as `TextBlock` / `ToolUseBlock`, so
 * the hand-rolled narrowing a raw-HTTP client would need is simply absent, and
 * what remains is PHPStan-level-9 clean without a single cast.
 *
 * Blocks this agent has no use for are dropped rather than rejected. A provider
 * is free to add block types — extended thinking arrived exactly this way — and
 * an agent that dies on one it has never seen is a fragile agent.
 */
final readonly class SdkResponseMapper
{
    public function toResult(Message $message): LlmCallResult
    {
        return new LlmCallResult(
            content: $this->blocks($message),
            stopReason: $message->stopReason ?? LlmCallResult::STOP_END_TURN,
            usage: new Usage(
                inputTokens: $message->usage->inputTokens,
                outputTokens: $message->usage->outputTokens,
            ),
        );
    }

    /** @return list<ContentBlock> */
    private function blocks(Message $message): array
    {
        $blocks = [];
        foreach ($message->content as $block) {
            if ($block instanceof SdkTextBlock) {
                $blocks[] = new TextBlock($block->text);

                continue;
            }
            if ($block instanceof SdkToolUseBlock) {
                $blocks[] = new ToolUseBlock($block->id, $block->name, $block->input);
            }
        }

        return $blocks;
    }
}
