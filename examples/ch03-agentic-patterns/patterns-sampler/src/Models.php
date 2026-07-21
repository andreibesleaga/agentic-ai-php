<?php

declare(strict_types=1);

namespace AgenticAi\Ch03\PatternsSampler;

/**
 * Model tiers, from env with sensible OpenRouter defaults (mirrors TS `models`).
 * MockLlm ignores these entirely — they matter only in live mode.
 */
final class Models
{
    public static function default(): string
    {
        $value = getenv('OPENROUTER_MODEL');

        return $value !== false && $value !== '' ? $value : 'google/gemini-2.5-flash';
    }

    public static function small(): string
    {
        $value = getenv('OPENROUTER_MODEL_SMALL');

        return $value !== false && $value !== '' ? $value : 'google/gemini-2.5-flash-lite';
    }

    public static function frontier(): string
    {
        $value = getenv('OPENROUTER_MODEL_FRONTIER');

        return $value !== false && $value !== '' ? $value : 'google/gemini-2.5-pro';
    }
}
