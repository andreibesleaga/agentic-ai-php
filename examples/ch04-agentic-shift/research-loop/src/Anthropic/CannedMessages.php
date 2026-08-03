<?php

declare(strict_types=1);

namespace AgenticAi\Ch04\ResearchLoop\Anthropic;

use AgenticAi\Ch04\ResearchLoop\WebSearchTool;

/**
 * Builds canned `messages.create` responses in the provider's own wire shape.
 *
 * One factory serves both the offline client and the tests, so the fake
 * responses a reader sees in the test suite are byte-identical to the ones the
 * key-less demo runs on — the Python port's `text_message()` /
 * `tool_use_message()` helpers, and the TypeScript test's `textResponse()` /
 * `toolResponse()`.
 */
final readonly class CannedMessages
{
    public function text(string $text): MessageResponse
    {
        return new MessageResponse(
            new ContentBlocks([['type' => 'text', 'text' => $text]]),
            'end_turn',
        );
    }

    /** @param array<string, mixed> $input */
    public function toolUse(string $toolUseId, array $input, string $name = WebSearchTool::NAME): MessageResponse
    {
        return new MessageResponse(
            new ContentBlocks([[
                'type' => 'tool_use',
                'id' => $toolUseId,
                'name' => $name,
                'input' => $input,
            ]]),
            'tool_use',
        );
    }

    /** A single turn carrying two tool_use blocks — the parallel-tool-call shape. */
    public function parallelToolUse(string $firstId, string $secondId, string $firstQuery, string $secondQuery): MessageResponse
    {
        return new MessageResponse(
            new ContentBlocks([
                ['type' => 'tool_use', 'id' => $firstId, 'name' => WebSearchTool::NAME, 'input' => ['query' => $firstQuery]],
                ['type' => 'tool_use', 'id' => $secondId, 'name' => WebSearchTool::NAME, 'input' => ['query' => $secondQuery]],
            ]),
            'tool_use',
        );
    }
}
