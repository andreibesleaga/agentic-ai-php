<?php

declare(strict_types=1);

namespace AgenticAi\Ch03\PatternsSampler;

/**
 * Returns {@see OpenRouterLlm} (wrapped in {@see FallbackLlm}) when
 * `OPENROUTER_API_KEY` is set, else a {@see MockLlm} primed with the demo's own
 * script. This one call is what lets identical demo code run live or fully
 * offline, and a failed live call fall back to the same script.
 */
final class LlmFactory
{
    /** @param list<string> $script */
    public static function make(array $script): Llm
    {
        $key = getenv('OPENROUTER_API_KEY');

        return ($key !== false && $key !== '')
            ? new FallbackLlm(new OpenRouterLlm($key), $script)
            : new MockLlm($script);
    }
}
