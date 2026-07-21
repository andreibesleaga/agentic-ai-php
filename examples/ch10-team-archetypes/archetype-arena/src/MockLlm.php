<?php

declare(strict_types=1);

namespace AgenticAi\Ch10\ArchetypeArena;

/**
 * Offline LLM: an ordered script of canned responses. Each `complete()` shifts
 * the next one; if the script runs dry it throws a clear error — a drained
 * script is a test bug, never silent wrong behaviour. Mirrors TS `MockLlm`
 * (llm.ts).
 */
final class MockLlm implements Llm
{
    /** @var list<string> */
    private array $script;

    /** @param list<string> $script */
    public function __construct(array $script)
    {
        $this->script = array_values($script);
    }

    public function isLive(): bool
    {
        return false;
    }

    public function complete(LlmRequest $request): LlmResponse
    {
        if ($this->script === []) {
            throw new \RuntimeException(
                'MockLlm script drained: no scripted response for the next request. '
                . 'The script is out of sync with the code path under test.',
            );
        }

        $text = array_shift($this->script);

        return new LlmResponse(
            $text,
            new Usage(
                self::estimateTokens($request->system . $request->user),
                self::estimateTokens($text),
            ),
        );
    }

    /** Deterministic token estimate for the mock: ceil(chars / 4), no floats involved. */
    public static function estimateTokens(string $text): int
    {
        return intdiv(strlen($text) + 3, 4);
    }
}
