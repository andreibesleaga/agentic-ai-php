<?php

declare(strict_types=1);

namespace AgenticAi\Ch13\PersonalAgent\Llm;

/**
 * The third arm of the seam: real call first, deterministic trace if it fails.
 *
 *   key absent             -> {@see OfflineLlmClient}   (chosen by the factory)
 *   key present, call ok   -> real Anthropic output
 *   key present, call dies -> the SAME deterministic output
 *
 * An expired key, a corporate proxy or a dropped connection degrades the demo;
 * it never crashes it, and the provider's error text never reaches the user.
 */
final readonly class SafeLlmClient implements LlmClient
{
    public function __construct(
        private LlmClient $live,
        private LlmClient $fallback,
    ) {
    }

    public function isLive(): bool
    {
        return true;
    }

    public function call(LlmProfile $profile, array $messages): LlmCallResult
    {
        try {
            return $this->live->call($profile, $messages);
        } catch (\Throwable) {
            // Deliberately broad, and deliberately `\Throwable` rather than the
            // SDK's exception base: a 200 without `content-type: application/json`
            // surfaces as a `TypeError` from inside the decoder. This is the
            // documented offline-fallback arm, not a swallowed error — every
            // other catch in this example is typed.
            return $this->fallback->call($profile, $messages);
        }
    }
}
