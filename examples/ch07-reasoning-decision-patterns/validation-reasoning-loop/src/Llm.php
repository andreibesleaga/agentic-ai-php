<?php

declare(strict_types=1);

namespace AgenticAi\Ch07\ValidationReasoningLoop;

/**
 * The ONE place this example can talk to a model.
 *
 * The whole offline-fallback invariant lives in this signature: `completeJson()`
 * returns **null** whenever the caller should fall back to its deterministic
 * script, and that covers all three arms —
 *
 *   - no key                              → null (see {@see OfflineLlm});
 *   - key set                             → a real OpenRouter completion;
 *   - key set but the call fails (network, non-2xx, timeout, malformed body)
 *                                         → **also** null, never an exception.
 *
 * "Return null, do not throw" is what keeps {@see LlmProposer} a two-line
 * fallback and keeps the entire test suite keyless and green.
 */
interface Llm
{
    /** @return string|null the raw JSON text, or null to use the offline path */
    public function completeJson(string $system, string $user): ?string;

    /** true = a real provider call will be attempted; false = deterministic offline. */
    public function isLive(): bool;
}
