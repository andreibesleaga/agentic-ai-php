<?php

declare(strict_types=1);

namespace AgenticAi\Ch03\PatternsSampler;

/**
 * The ONE seam between every demo and a model (mirrors the TS `Llm` interface).
 * Two implementations sit behind it: {@see OpenRouterLlm} for real calls, and
 * {@see MockLlm} for a deterministic, ordered script queue used offline and in
 * every test. {@see LlmFactory::make()} picks between them on
 * `OPENROUTER_API_KEY`.
 */
interface Llm
{
    public function complete(LlmRequest $request): LlmResponse;

    /** true = talking to a real provider; false = deterministic mock. */
    public function isLive(): bool;
}
