<?php

declare(strict_types=1);

namespace AgenticAi\Ch04\ResearchLoop\Anthropic;

/**
 * The third arm of the LLM seam: real call first, deterministic trace if it
 * fails.
 *
 *   key absent            -> {@see OfflineClient}            (chosen by the factory)
 *   key present, call ok  -> real Anthropic output
 *   key present, call dies-> the SAME deterministic output
 *
 * An expired key, a corporate proxy or a dropped connection degrades the demo;
 * it never crashes it and never leaks the provider's error text.
 */
final readonly class SafeClient implements MessagesClient
{
    public function __construct(
        private MessagesClient $live,
        private MessagesClient $fallback,
    ) {
    }

    public function isLive(): bool
    {
        return true;
    }

    public function create(MessageRequest $request): MessageResponse
    {
        try {
            return $this->live->create($request);
        } catch (\Throwable) {
            // Deliberately broad: this is the documented offline-fallback arm,
            // not a swallowed error. Every other catch in this example is typed.
            return $this->fallback->create($request);
        }
    }
}
