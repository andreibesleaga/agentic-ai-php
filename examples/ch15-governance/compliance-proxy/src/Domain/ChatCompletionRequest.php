<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Domain;

/**
 * The subset of an OpenAI chat-completion request the proxy inspects.
 *
 * Deliberately *not* the whole payload: unknown fields (`temperature`,
 * `stream`, …) are never modelled here, they travel upstream verbatim in the
 * original request bytes. Parsing only what we police keeps the proxy from
 * becoming a schema that has to track the provider's API.
 */
final readonly class ChatCompletionRequest
{
    /**
     * @param list<ChatMessage> $messages
     * @param list<ChatTool>    $tools
     */
    public function __construct(
        public string $model,
        public array $messages,
        public ?int $maxTokens = null,
        public array $tools = [],
    ) {
    }

    /**
     * All message text joined with a single space — what the firewall and the
     * PII detector scan. Messages with no content are skipped, as in the
     * TypeScript original.
     */
    public function combinedContent(): string
    {
        $texts = [];
        foreach ($this->messages as $message) {
            if ($message->content !== null && $message->content !== '') {
                $texts[] = $message->content;
            }
        }

        return implode(' ', $texts);
    }
}
