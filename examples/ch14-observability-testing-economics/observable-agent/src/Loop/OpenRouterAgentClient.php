<?php

declare(strict_types=1);

namespace AgenticAi\Ch14\ObservableAgent\Loop;

use OpenAI\Contracts\ClientContract;

/**
 * The live loop client: `openai-php/client` pointed at OpenRouter's
 * OpenAI-shaped surface via `withBaseUri()` — the same configuration ch03 and
 * ch10 use.
 *
 * On any provider failure it degrades to `$fallback` rather than throwing.
 * That is the third arm of the repo's LLM-seam invariant, and here it earns
 * its keep twice over: the guardrails own this run's failure taxonomy
 * (`budget-exhausted`, `wall-clock-exceeded`, `iteration-cap`,
 * `verifier-rejected`), and letting a transport error escape would smuggle a
 * fifth, undeclared failure mode past them.
 */
final class OpenRouterAgentClient implements AgentClient
{
    public function __construct(
        private readonly ClientContract $sdk,
        private readonly AgentClient $fallback,
    ) {
    }

    public function chat(string $model, int $maxTokens, array $messages): ChatReply
    {
        try {
            $response = $this->sdk->chat()->create([
                'model' => $model,
                'max_tokens' => $maxTokens,
                'messages' => $messages,
            ]);
        } catch (\Throwable) {
            // Broad on purpose: a 429, a rejected key and a truncated body are
            // all "no usable answer", and none of them is this loop's business.
            return $this->fallback->chat($model, $maxTokens, $messages);
        }

        $usage = $response->usage;

        return new ChatReply(
            content: $response->choices[0]->message->content ?? '',
            promptTokens: $usage === null ? 0 : $usage->promptTokens,
            completionTokens: $usage === null ? 0 : ($usage->completionTokens ?? 0),
        );
    }
}
