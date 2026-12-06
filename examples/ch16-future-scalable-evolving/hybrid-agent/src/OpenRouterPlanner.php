<?php

declare(strict_types=1);

namespace AgenticAi\Ch16\HybridAgent;

use OpenAI\Contracts\ClientContract;
use OpenAI\Responses\Chat\CreateResponse;

/**
 * Arms 2 and 3 of the offline-fallback seam: `openai-php/client` pointed at OpenRouter, in
 * JSON-object mode, degrading to {@see OfflinePlanner} on any failure.
 *
 * The prompt, the model id, the 1024-token cap and the tool catalogue line are
 * reproduced verbatim from the TypeScript `src/llm.ts` — they are printed in the
 * book, so all three ports must send the same bytes.
 *
 * Two failure modes, treated differently on purpose:
 *
 *  - the **call** fails (429, bad key, truncated body) → arm 3: return the same
 *    plan the keyless path returns. The loop keeps its shape and the provider's
 *    error text never reaches the trace.
 *  - the **model** replies with prose instead of JSON → *not* a fallback. That
 *    is a model failure, so we hand the orchestrator something that will fail
 *    schema validation and let the loop retry, exactly as the TypeScript does.
 */
final readonly class OpenRouterPlanner implements Planner
{
    /** OpenAI-compatible base URL; the SDK appends `/chat/completions`. */
    public const string OPENROUTER_BASE_URL = 'https://openrouter.ai/api/v1';

    public const string DEFAULT_MODEL = '~google/gemini-flash-latest';

    private const int MAX_TOKENS = 1024;

    /** How much of a non-JSON reply is kept for the trace. */
    private const int PARSE_ERROR_EXCERPT = 200;

    public const string SYSTEM_PROMPT = <<<'PROMPT'
        You are the planner of a small hybrid agent. Reply with a JSON object that matches the schema:
        { "steps": [
            { "kind": "tool", "tool": "<tool name>", "args": { ... } }
          | { "kind": "exec", "command": "<shell command>" }
        ] }

        Rules:
        - Return ONLY valid JSON, no prose, no markdown fences.
        - "steps" must contain at least one step.
        - Use "tool" for typed MCP tool calls. Use "exec" for sandboxed shell commands.
        - Do not invent tool names — only call tools listed in the user message.
        - If the goal is already satisfied by the trace, return a single trivial step that prints "done".

        PROMPT;

    public const string TOOL_CATALOG = 'Available MCP tools: query_orders({customerId: uuid, limit: int<=50})';

    public function __construct(
        private ClientContract $sdk,
        private Planner $fallback,
        private string $model = self::DEFAULT_MODEL,
    ) {
    }

    public function propose(string $goal, array $prior): PlanProposal
    {
        try {
            return $this->complete($goal, $prior);
        } catch (\Throwable) {
            // Arm 3. The broad catch is deliberate: a 429, a rejected key and a
            // malformed body are all "no usable plan", and none of them is a
            // reason to abort a run that has a perfectly good offline answer.
            return $this->fallback->propose($goal, $prior);
        }
    }

    public function isLive(): bool
    {
        return true;
    }

    /**
     * The user turn: the goal, the trace so far, and what the agent may call.
     *
     * @param list<array<string, mixed>> $prior
     */
    public static function userMessage(string $goal, array $prior): string
    {
        $lines = ["Goal: {$goal}"];
        if ($prior !== []) {
            $lines[] = 'Prior trace: ' . json_encode($prior, \JSON_THROW_ON_ERROR);
        }
        $lines[] = self::TOOL_CATALOG;

        return implode("\n", $lines);
    }

    /** @param list<array<string, mixed>> $prior */
    private function complete(string $goal, array $prior): PlanProposal
    {
        // Response extraction sits inside the try on purpose: a 200 with the
        // wrong shape must degrade like any other provider failure.
        $response = $this->sdk->chat()->create([
            'model' => $this->model,
            'max_tokens' => self::MAX_TOKENS,
            'response_format' => ['type' => 'json_object'],
            'messages' => [
                ['role' => 'system', 'content' => self::SYSTEM_PROMPT],
                ['role' => 'user', 'content' => self::userMessage($goal, $prior)],
            ],
        ]);

        $text = $response->choices[0]->message->content ?? '{}';

        return new PlanProposal(self::tokensUsed($response), self::decode($text));
    }

    /**
     * `(r.usage?.prompt_tokens ?? 0) + (r.usage?.completion_tokens ?? 0)` in the
     * TypeScript: a provider that reports no usage block costs the budget meter
     * nothing, which is a deliberate under-count rather than a guess.
     */
    private static function tokensUsed(CreateResponse $response): int
    {
        $usage = $response->usage;
        if ($usage === null) {
            return 0;
        }

        return $usage->promptTokens + ($usage->completionTokens ?? 0);
    }

    private static function decode(string $text): mixed
    {
        try {
            return json_decode($text, true, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return ['_parseError' => substr($text, 0, self::PARSE_ERROR_EXCERPT)];
        }
    }
}
