<?php

declare(strict_types=1);

namespace AgenticAi\Ch13\PersonalAgent;

use AgenticAi\Ch13\PersonalAgent\Llm\ContentBlock;
use AgenticAi\Ch13\PersonalAgent\Llm\ImageBlock;
use AgenticAi\Ch13\PersonalAgent\Llm\LlmMessage;
use AgenticAi\Ch13\PersonalAgent\Llm\TextBlock;
use AgenticAi\Ch13\PersonalAgent\Llm\ToolResultBlock;

/**
 * The growing message list of one run, and the only place that knows how a
 * {@see ChannelMessage} becomes an Anthropic first turn.
 *
 * Splitting it out of {@see Orchestrator} keeps the multi-modal detail — a
 * base64 image rides alongside the text in the *same* user turn, which is what
 * makes the model able to answer "what does this screenshot say?" — in a file
 * you can read on its own.
 */
final class Conversation
{
    /** @var list<LlmMessage> */
    private array $messages;

    private function __construct(LlmMessage $first)
    {
        $this->messages = [$first];
    }

    public static function startedBy(ChannelMessage $message): self
    {
        /** @var list<ContentBlock> $content */
        $content = [new TextBlock($message->text)];
        if ($message->imageBase64 !== null && $message->imageMime !== null) {
            $content[] = new ImageBlock($message->imageMime, $message->imageBase64);
        }

        return new self(LlmMessage::fromUser($content));
    }

    /** @return list<LlmMessage> */
    public function messages(): array
    {
        return $this->messages;
    }

    /** @param list<ContentBlock> $content */
    public function recordAssistant(array $content): void
    {
        $this->messages[] = LlmMessage::fromAssistant($content);
    }

    /**
     * Tool results go back as a *user* turn. That is the Messages API's shape,
     * not a quirk of this example: the model spoke, the environment answered.
     *
     * @param list<ToolResultBlock> $results
     */
    public function recordToolResults(array $results): void
    {
        $this->messages[] = LlmMessage::fromUser($results);
    }
}
