<?php

declare(strict_types=1);

namespace AgenticAi\Ch11\ConciergeVendor;

/**
 * The one seam between this example and a language model (§7.1).
 *
 * `llm.ts` calls OpenRouter with bare `fetch`; here the call sits behind an
 * interface so all three arms of the offline-fallback invariant — no key, live
 * key, live key that throws — are exercised with no network and no key.
 * {@see OpenRouterCompleter} is the only production implementation.
 */
interface ChatCompleter
{
    /**
     * @return string the model's completion; may be empty, which {@see Llm}
     *                treats exactly as `llm.ts` does — fall back to the template
     * @throws \Throwable on any transport or provider failure
     */
    public function complete(string $prompt): string;
}
