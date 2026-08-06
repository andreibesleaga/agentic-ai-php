<?php

declare(strict_types=1);

namespace AgenticAi\Ch13\PersonalAgent\Llm;

/**
 * One block of an Anthropic message's `content` array.
 *
 * Four implementations cover everything this agent sends or receives: text from
 * either side, `tool_use` when the model wants the filesystem, `tool_result`
 * when we answer it, and `image` when a channel forwarded a screenshot. The
 * interface is empty on purpose — a block is a value, and the one operation
 * anybody performs on it (turning it into an SDK request object) belongs to
 * {@see SdkContentMapper}, not to the value itself. That is what keeps the
 * offline path free of every Anthropic type.
 */
interface ContentBlock
{
    /** The Anthropic wire discriminator: `text`, `tool_use`, `tool_result`, `image`. */
    public function type(): string;
}
