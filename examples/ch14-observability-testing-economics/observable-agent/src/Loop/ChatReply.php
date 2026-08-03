<?php

declare(strict_types=1);

namespace AgenticAi\Ch14\ObservableAgent\Loop;

/** The slice of a chat completion the loop reads: the text, and what it cost. */
final readonly class ChatReply
{
    public function __construct(
        public string $content,
        public int $promptTokens = 0,
        public int $completionTokens = 0,
    ) {
    }

    /** What the budget meter actually spends. */
    public function totalTokens(): int
    {
        return $this->promptTokens + $this->completionTokens;
    }
}
