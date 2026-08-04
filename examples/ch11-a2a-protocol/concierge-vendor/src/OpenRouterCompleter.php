<?php

declare(strict_types=1);

namespace AgenticAi\Ch11\ConciergeVendor;

use OpenAI;
use OpenAI\Contracts\ClientContract;

/**
 * Live arm of the seam: OpenRouter's chat-completions endpoint, reached through
 * `openai-php/client` pointed at OpenRouter's OpenAI-compatible base URI.
 *
 * `llm.ts` posts to `https://openrouter.ai/api/v1/chat/completions` with bare
 * `fetch`; the model default and `max_tokens` below are its literals.
 */
final class OpenRouterCompleter implements ChatCompleter
{
    /** Same default model `llm.ts` uses. */
    public const string DEFAULT_MODEL = 'anthropic/claude-haiku-4.5';

    private const string BASE_URI = 'openrouter.ai/api/v1';

    /** `max_tokens: 60` — verbatim from llm.ts. */
    private const int MAX_TOKENS = 60;

    private readonly ClientContract $client;

    public function __construct(
        string $apiKey,
        private readonly string $model = self::DEFAULT_MODEL,
        ?ClientContract $client = null,
    ) {
        $this->client = $client ?? OpenAI::factory()
            ->withApiKey($apiKey)
            ->withBaseUri(self::BASE_URI)
            ->make();
    }

    public function complete(string $prompt): string
    {
        $response = $this->client->chat()->create([
            'model' => $this->model,
            'max_tokens' => self::MAX_TOKENS,
            'messages' => [['role' => 'user', 'content' => $prompt]],
        ]);

        return $response->choices[0]->message->content ?? '';
    }
}
