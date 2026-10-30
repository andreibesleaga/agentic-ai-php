<?php

declare(strict_types=1);

namespace AgenticAi\Ch10\ArchetypeArena;

/**
 * The selection point: a live `OpenRouterLlm` (wrapped in `FallbackLlm`, so a
 * failed call continues from the script) when `OPENROUTER_API_KEY` is set,
 * otherwise a `MockLlm` driven by the caller's script. Every archetype class
 * exposes its own `script()`, so an offline run is fully deterministic.
 * Mirrors TS `makeLlm()` (llm.ts).
 */
final class LlmFactory
{
    /** @param list<string> $script */
    public static function make(array $script): Llm
    {
        $apiKey = self::apiKey();

        return $apiKey !== null
            ? new FallbackLlm(new OpenRouterLlm($apiKey), $script)
            : new MockLlm($script);
    }

    private static function apiKey(): ?string
    {
        $value = getenv('OPENROUTER_API_KEY');
        if (is_string($value) && $value !== '') {
            return $value;
        }
        $value = $_ENV['OPENROUTER_API_KEY'] ?? $_SERVER['OPENROUTER_API_KEY'] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }
}
