<?php

declare(strict_types=1);

namespace AgenticAi\Ch10\ArchetypeArena;

/**
 * The one agent primitive every archetype is built from. `Agent::make(role,
 * systemPrompt, llm)->ask()` does exactly one thing: a single LLM call whose
 * text is parsed as JSON and validated by a caller-supplied validator at the
 * boundary. On a validation failure it feeds the *typed* error back to the
 * model and retries once (§3.2.3 "digital common sense"); a second failure
 * throws. `ask()` reports how many underlying calls it made and their summed
 * usage so the caller's `MetricsCollector` can account for the retry.
 * Mirrors TS `makeAgent()` / `Agent.ask()` (agent.ts).
 */
final class Agent
{
    private function __construct(
        public readonly string $role,
        private readonly string $systemPrompt,
        private readonly Llm $llm,
    ) {
    }

    public static function make(string $role, string $systemPrompt, Llm $llm): self
    {
        return new self($role, $systemPrompt, $llm);
    }

    /**
     * @template T
     * @param callable(mixed): T $validate Decodes+validates the parsed JSON;
     *   must throw `InvalidArgumentException` on failure and return the typed
     *   value on success.
     * @return AskResult<T>
     */
    public function ask(string $user, callable $validate, ?string $model = null): AskResult
    {
        $first = $this->llm->complete(new LlmRequest($this->systemPrompt, $user, $model, true));

        try {
            return new AskResult(self::parse($first->text, $validate), $first->usage, 1);
        } catch (\InvalidArgumentException $e) {
            $error = $e->getMessage();
        }

        // Retry once with the typed error fed back to the model.
        $retryUser = $user . "\n\nYour previous reply was rejected. " . $error . "\n"
            . 'Return ONLY a JSON object that satisfies the schema, no prose, no fences.';
        $second = $this->llm->complete(new LlmRequest($this->systemPrompt, $retryUser, $model, true));
        $usage = $first->usage->plus($second->usage);

        try {
            return new AskResult(self::parse($second->text, $validate), $usage, 2);
        } catch (\InvalidArgumentException $e) {
            throw new \RuntimeException(
                sprintf('Agent "%s" produced unparseable output twice. Last error: %s', $this->role, $e->getMessage()),
            );
        }
    }

    /**
     * Decodes the model's text as JSON and hands it to the caller's
     * validator. Throws `InvalidArgumentException` — on bad JSON directly, or
     * propagated from `$validate` — so `ask()` can drive its single retry
     * from one catch site instead of an ok/value/error tuple.
     *
     * @template T
     * @param callable(mixed): T $validate
     * @return T
     */
    private static function parse(string $text, callable $validate): mixed
    {
        $decoded = json_decode(self::stripFences($text), true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new \InvalidArgumentException('Response was not valid JSON. Received: ' . substr($text, 0, 160));
        }

        return $validate($decoded);
    }

    /** Some models wrap JSON in ```json fences even when asked not to. */
    private static function stripFences(string $text): string
    {
        $t = trim($text);
        if (preg_match('/^```(?:json)?\s*([\s\S]*?)\s*```$/', $t, $m) === 1) {
            return trim($m[1]);
        }

        return $t;
    }
}
