<?php

declare(strict_types=1);

namespace AgenticAi\Ch13\PersonalAgent\Llm;

use Anthropic\Messages\Base64ImageSource;
use Anthropic\Messages\ImageBlockParam;
use Anthropic\Messages\TextBlockParam;
use Anthropic\Messages\ToolResultBlockParam;
use Anthropic\Messages\ToolUseBlockParam;

/**
 * Outbound content blocks: this example's vocabulary → the SDK's request types.
 *
 * It is its own class, and separate again from {@see SdkResponseMapper}, for a
 * measurable reason as well as an honest one. The honest one is SRP — sending a
 * request and reading a reply are different jobs. The measurable one is that
 * naming this many provider types in one class blows the repository's coupling
 * budget, and that budget noticed the split before a reviewer did.
 */
final readonly class SdkContentMapper
{
    public function toParam(ContentBlock $block): TextBlockParam|ToolUseBlockParam|ToolResultBlockParam|ImageBlockParam
    {
        return match (true) {
            $block instanceof ToolUseBlock => ToolUseBlockParam::with(
                id: $block->id,
                input: $block->input,
                name: $block->name,
            ),
            $block instanceof ToolResultBlock => ToolResultBlockParam::with(
                toolUseID: $block->toolUseId,
                content: $block->content,
                isError: $block->isError,
            ),
            $block instanceof ImageBlock => ImageBlockParam::with(
                source: Base64ImageSource::with(data: $block->data, mediaType: $block->mime->value),
            ),
            // Text is the default rather than a case: it is the only block whose
            // shape a fifth implementation could not silently break.
            default => TextBlockParam::with(text: $block instanceof TextBlock ? $block->text : ''),
        };
    }
}
