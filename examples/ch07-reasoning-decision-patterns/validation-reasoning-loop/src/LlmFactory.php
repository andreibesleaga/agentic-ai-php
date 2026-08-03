<?php

declare(strict_types=1);

namespace AgenticAi\Ch07\ValidationReasoningLoop;

/**
 * Picks the arm of the seam this machine can actually use: a real
 * {@see OpenRouterLlm} when `OPENROUTER_API_KEY` is set, and {@see OfflineLlm}
 * otherwise.
 *
 * The environment is read here and nowhere else, and it is injectable, so tests
 * describe a keyed or keyless machine without touching the real one.
 */
final readonly class LlmFactory
{
    /** @param array<string,string>|null $env defaults to the process environment */
    public function __construct(private ?array $env = null)
    {
    }

    public function make(): Llm
    {
        $key = $this->value('OPENROUTER_API_KEY');
        if ($key === '') {
            return new OfflineLlm();
        }

        $model = $this->value('OPENROUTER_MODEL');

        return new OpenRouterLlm($key, $model !== '' ? $model : OpenRouterLlm::DEFAULT_MODEL);
    }

    private function value(string $name): string
    {
        if ($this->env !== null) {
            return trim($this->env[$name] ?? '');
        }

        $value = getenv($name);

        return $value === false ? '' : trim($value);
    }
}
