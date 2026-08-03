<?php

declare(strict_types=1);

namespace AgenticAi\Ch14\ObservableAgent\Loop;

use AgenticAi\Ch14\ObservableAgent\Tracing\Tracer;

/**
 * One traced model call — the `agent.plan` span.
 *
 * The GenAI semantic-convention attributes (§14.3) are set here and nowhere
 * else, which is what makes acceptance criterion (a) — "every step emits a
 * span with GenAI attributes" — a single testable place rather than a habit.
 *
 * Per §14.2.3, only metadata goes on the span: the model id, the iteration
 * number, and the token counts. Never the prompt, never the reply.
 */
final class Planner
{
    /** The per-call output cap, from the TypeScript original. */
    public const int MAX_OUTPUT_TOKENS = 1024;

    public function __construct(
        private readonly AgentClient $client,
        private readonly Tracer $tracer,
    ) {
    }

    /** @param list<array{role: string, content: string}> $messages */
    public function plan(string $model, int $iteration, array $messages): ChatReply
    {
        $span = $this->tracer->start('agent.plan');
        $span->setAttribute('agent.iteration', $iteration)
            ->setAttribute('gen_ai.system', 'openrouter')
            ->setAttribute('gen_ai.operation.name', 'chat')
            ->setAttribute('gen_ai.request.model', $model);

        try {
            $reply = $this->client->chat($model, self::MAX_OUTPUT_TOKENS, $messages);
            $span->setAttribute('gen_ai.usage.input_tokens', $reply->promptTokens)
                ->setAttribute('gen_ai.usage.output_tokens', $reply->completionTokens);

            return $reply;
        } finally {
            $span->end();
        }
    }
}
