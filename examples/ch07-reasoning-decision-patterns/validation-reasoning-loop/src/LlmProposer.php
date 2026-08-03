<?php

declare(strict_types=1);

namespace AgenticAi\Ch07\ValidationReasoningLoop;

/**
 * System-1 hypothesis generation, backed by a real model when one is available.
 *
 * The prompt is the TypeScript original's verbatim, including the part that
 * matters most: after a refusal it tells the model **why**, so the next attempt
 * is a correction rather than a retry.
 *
 * Every path that is not a parsed JSON object falls back to the scripted
 * proposer — no key, a provider error, a non-2xx, or prose where JSON was asked
 * for. A **fresh** {@see ScriptedProposer} is built for each fallback, matching
 * the TypeScript original's `makeScriptedProposer()(goal, prior)`, so a
 * fallback always yields the first scripted plan rather than advancing a cursor.
 */
final readonly class LlmProposer implements Proposer
{
    public const string SYSTEM_PROMPT = <<<'PROMPT'
        You are a plan proposer. Output a JSON object matching:
        { "steps": [ { "id": string, "tool": string, "args": object, "evidence": string[] (>=1) } ] }
        Available tools: search, validate-evidence, draft, execute.
        Required tools (must appear): search, validate-evidence.
        Every step needs at least one evidence citation. Avoid duplicate tool calls. At most one "execute" step.
        PROMPT;

    public function __construct(private Llm $llm)
    {
    }

    public function propose(string $goal, ?Rejection $prior): mixed
    {
        $text = $this->llm->completeJson(self::SYSTEM_PROMPT, $this->userPrompt($goal, $prior));
        if ($text === null) {
            return $this->scripted($goal, $prior);
        }

        try {
            /** @var mixed $decoded */
            $decoded = json_decode($text, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return $this->scripted($goal, $prior);
        }

        return $decoded;
    }

    private function userPrompt(string $goal, ?Rejection $prior): string
    {
        return "Goal: {$goal}\n" . $this->priorNote($prior) . "\nReturn ONLY the JSON, no prose.";
    }

    private function priorNote(?Rejection $prior): string
    {
        if ($prior === null) {
            return 'This is your first attempt.';
        }

        $step = $prior->offendingStepId !== null ? " (step {$prior->offendingStepId})" : '';

        return "Your previous plan was rejected: {$prior->reason->value}{$step}. Fix it.";
    }

    private function scripted(string $goal, ?Rejection $prior): mixed
    {
        return (new ScriptedProposer())->propose($goal, $prior);
    }
}
