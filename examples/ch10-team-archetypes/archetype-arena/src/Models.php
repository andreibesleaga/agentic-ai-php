<?php

declare(strict_types=1);

namespace AgenticAi\Ch10\ArchetypeArena;

/**
 * Model-tier defaults, overridable via env — same three tiers as the TS
 * seam (`MODEL`, `MODEL_SMALL`, `MODEL_FRONTIER` in llm.ts), all defaulting
 * to the Gemini 2.5 family via OpenRouter.
 */
final class Models
{
    public static function default(): string
    {
        return self::env('OPENROUTER_MODEL') ?? '~google/gemini-flash-latest';
    }

    public static function small(): string
    {
        return self::env('OPENROUTER_MODEL_SMALL') ?? '~anthropic/claude-haiku-latest';
    }

    public static function frontier(): string
    {
        return self::env('OPENROUTER_MODEL_FRONTIER') ?? '~google/gemini-pro-latest';
    }

    private static function env(string $name): ?string
    {
        $value = getenv($name);
        if ($value !== false && $value !== '') {
            return $value;
        }
        $value = $_ENV[$name] ?? $_SERVER[$name] ?? null;
        return is_string($value) && $value !== '' ? $value : null;
    }
}
