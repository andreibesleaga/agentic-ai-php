<?php

declare(strict_types=1);

namespace AgenticAi\Ch13\PersonalAgent\Llm;

/**
 * The LLM seam: one model call, and nothing else.
 *
 * {@see Orchestrator} depends on this interface and never on Anthropic, which
 * is what lets the whole agent — tool dispatch, budget, telemetry, the CLI
 * channel, the real MCP subprocess — run end to end with no API key.
 *
 * Three implementations sit behind it:
 * {@see SdkLlmClient} (the official SDK over real HTTPS), {@see OfflineLlmClient}
 * (a deterministic scripted trace) and {@see SafeLlmClient} (the first, with the
 * second as a safety net). {@see LlmClientFactory} picks between them.
 */
interface LlmClient
{
    /**
     * @param list<LlmMessage> $messages the conversation so far, oldest first
     */
    public function call(LlmProfile $profile, array $messages): LlmCallResult;

    /** true = talking to the real provider; false = deterministic stand-in. */
    public function isLive(): bool;
}
