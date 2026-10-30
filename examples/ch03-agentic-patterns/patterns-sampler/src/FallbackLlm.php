<?php

declare(strict_types=1);

namespace AgenticAi\Ch03\PatternsSampler;

/**
 * The third arm of the offline-fallback seam:
 *
 *   key absent             -> {@see MockLlm}            (chosen by the factory)
 *   key present, call ok   -> real OpenRouter output
 *   key present, call dies -> the demo's own script, from the failed call on
 *
 * On the first failure it writes one line to stderr and switches to a
 * {@see MockLlm} primed with the script entries not yet "used" by live calls,
 * so the transcript stays aligned. An expired key, a proxy or a dropped
 * connection degrades the demo; it never crashes it.
 */
final class FallbackLlm implements Llm
{
    private int $calls = 0;

    private ?MockLlm $offline = null;

    /**
     * @param list<string> $script the same script the offline run uses
     * @param resource|null $log where the one-line warning goes (STDERR by default)
     */
    public function __construct(
        private readonly Llm $live,
        private readonly array $script,
        private readonly mixed $log = null,
    ) {
    }

    public function isLive(): bool
    {
        return $this->offline === null;
    }

    public function complete(LlmRequest $request): LlmResponse
    {
        if ($this->offline === null) {
            try {
                $response = $this->live->complete($request);
                $this->calls++;

                return $response;
            } catch (\Throwable $error) {
                // Deliberately broad: this is the documented fallback arm.
                fwrite($this->log ?? STDERR, 'live call failed (' . $error::class . "); continuing offline\n");
                $this->offline = new MockLlm(array_slice($this->script, $this->calls));
            }
        }

        return $this->offline->complete($request);
    }
}
