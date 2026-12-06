<?php

declare(strict_types=1);

namespace AgenticAi\Ch14\ObservableAgent;

/**
 * §14.9 — hard guardrails and the model trio.
 *
 * The four numeric constants come straight from the manuscript PRD (§14.9.1)
 * and are reproduced here **unchanged**: they are the whole point of the
 * example, so nothing about them is "tuned" for PHP.
 *
 * Model ids default to OpenRouter free-tier-friendly choices but are
 * overridable via env so a reader can swap them without editing source. They
 * are read through methods rather than pinned as constants because the
 * environment is not known at class-load time; the *numbers* stay constants,
 * because those must never vary.
 */
final class Config
{
    /** Hard token ceiling for a whole run. */
    public const int MAX_TOKENS = 50_000;

    /** Hard cap on ReAct iterations. */
    public const int MAX_ITERATIONS = 8;

    /** Hard wall-clock ceiling for a whole run, in milliseconds. */
    public const int MAX_WALL_CLOCK_MS = 30_000;

    /** Fraction of the token budget at which the circuit breaker degrades the model. */
    public const float DEGRADE_AT = 0.75;

    /**
     * OpenAI-compatible base URL (the path includes `/api/v1`).
     * `openai-php/client` appends `/chat/completions`, hitting OpenRouter's
     * OpenAI-shaped surface.
     */
    public const string OPENROUTER_BASE_URL = 'https://openrouter.ai/api/v1';

    /**
     * Anthropic-compatible base URL — note the missing `/v1`. The Anthropic
     * Messages API appends its own `/v1/messages`, so we point at `/api` and
     * the path is completed to OpenRouter's `/api/v1/messages` endpoint.
     */
    public const string OPENROUTER_ANTHROPIC_BASE_URL = 'https://openrouter.ai/api';

    public const string DEFAULT_PRIMARY_MODEL = '~google/gemini-flash-latest';

    public const string DEFAULT_SMALL_MODEL = '~anthropic/claude-haiku-latest';

    /** Deliberately a different family from the loop — see §14.6.2. */
    public const string DEFAULT_VERIFIER_MODEL = '~openai/gpt-mini-latest';

    public function primaryModel(): string
    {
        return $this->env('OPENROUTER_MODEL_PRIMARY') ?? self::DEFAULT_PRIMARY_MODEL;
    }

    public function smallModel(): string
    {
        return $this->env('OPENROUTER_MODEL_SMALL') ?? self::DEFAULT_SMALL_MODEL;
    }

    public function verifierModel(): string
    {
        return $this->env('OPENROUTER_MODEL_VERIFIER') ?? self::DEFAULT_VERIFIER_MODEL;
    }

    /**
     * The key, or null when there is none.
     *
     * The TypeScript original throws here; this port returns null and lets the
     * client factory pick the offline lane instead, because this repo's suite
     * has to be green with no key at all.
     */
    public function apiKey(): ?string
    {
        return $this->env('OPENROUTER_API_KEY');
    }

    private function env(string $name): ?string
    {
        $value = getenv($name);

        return ($value === false || $value === '') ? null : $value;
    }
}
