<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Domain;

/**
 * One message in an OpenAI chat-completion request.
 *
 * `content` is nullable because an assistant turn that only carries tool calls
 * has no text — the firewall and the PII detector must skip those rather than
 * scan the string "null".
 */
final readonly class ChatMessage
{
    public function __construct(
        public string $role,
        public ?string $content = null,
    ) {
    }
}
