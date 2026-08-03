<?php

declare(strict_types=1);

namespace AgenticAi\Ch04\ResearchLoop\Anthropic;

/**
 * The LLM seam: `client.messages.create(...)`, and nothing else.
 *
 * Four implementations sit behind it — {@see AnthropicClient} (real HTTPS),
 * {@see OfflineClient} (deterministic key-less trace), {@see ScriptedClient}
 * (the ordered queue the tests inject) and {@see SafeClient} (real call with
 * the offline trace as a safety net). The loop depends on this interface only,
 * which is what makes the whole example runnable with no API key.
 */
interface MessagesClient
{
    public function create(MessageRequest $request): MessageResponse;

    /** true = talking to the real provider; false = deterministic stand-in. */
    public function isLive(): bool;
}
