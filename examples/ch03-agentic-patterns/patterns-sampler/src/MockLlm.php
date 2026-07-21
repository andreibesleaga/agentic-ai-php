<?php

declare(strict_types=1);

namespace AgenticAi\Ch03\PatternsSampler;

/**
 * Deterministic mock: an ordered queue of canned reply strings. Each
 * `complete()` shifts the next reply; a drained queue throws (a test/demo bug
 * is loud, never silent). Usage is estimated as `ceil(chars / 4)` — no
 * randomness, no clock — so token assertions are stable.
 */
final class MockLlm implements Llm
{
    /** @var list<string> */
    private array $queue;

    private int $index = 0;

    /** @param list<string> $script */
    public function __construct(array $script)
    {
        $this->queue = array_values($script);
    }

    public function isLive(): bool
    {
        return false;
    }

    public function complete(LlmRequest $request): LlmResponse
    {
        if ($this->index >= count($this->queue)) {
            throw new \RuntimeException(sprintf(
                'MockLlm script drained after %d call(s): no canned reply for the next complete(). '
                . 'Extend the demo\'s script() to match the run.',
                $this->index,
            ));
        }

        $text = $this->queue[$this->index];
        $this->index++;

        return new LlmResponse(
            text: $text,
            promptTokens: intdiv(strlen($request->system) + strlen($request->user) + 3, 4),
            completionTokens: intdiv(strlen($text) + 3, 4),
        );
    }

    /** How many scripted replies remain — handy in tests. */
    public function remaining(): int
    {
        return count($this->queue) - $this->index;
    }
}
