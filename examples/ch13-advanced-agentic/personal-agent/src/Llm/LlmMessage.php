<?php

declare(strict_types=1);

namespace AgenticAi\Ch13\PersonalAgent\Llm;

/** One conversation turn: who spoke, and the content blocks they produced. */
final readonly class LlmMessage
{
    /** @param list<ContentBlock> $content */
    public function __construct(
        public Role $role,
        public array $content,
    ) {
    }

    /** @param list<ContentBlock> $content */
    public static function fromUser(array $content): self
    {
        return new self(Role::User, $content);
    }

    /** @param list<ContentBlock> $content */
    public static function fromAssistant(array $content): self
    {
        return new self(Role::Assistant, $content);
    }
}
