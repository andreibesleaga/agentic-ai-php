<?php

declare(strict_types=1);

namespace AgenticAi\Ch03\PatternsSampler;

use OpenAI;
use OpenAI\Client;

/**
 * Wraps `openai-php/client`, pointed at OpenRouter. Returns real token usage.
 * `jsonMode` maps to `response_format: {type: "json_object"}`.
 */
final readonly class OpenRouterLlm implements Llm
{
    private const string BASE_URI = 'openrouter.ai/api/v1';

    private Client $client;

    public function __construct(?string $apiKey = null)
    {
        $key = $apiKey ?? (getenv('OPENROUTER_API_KEY') ?: '');
        $this->client = OpenAI::factory()
            ->withApiKey($key)
            ->withBaseUri(self::BASE_URI)
            ->make();
    }

    public function isLive(): bool
    {
        return true;
    }

    public function complete(LlmRequest $request): LlmResponse
    {
        $parameters = [
            'model' => $request->model ?? Models::default(),
            // 4096, not the printed 1024: a reasoning model can spend a small budget on
            // thinking alone and return an empty reply.
            'max_tokens' => 4096,
            'messages' => [
                ['role' => 'system', 'content' => $request->system],
                ['role' => 'user', 'content' => $request->user],
            ],
        ];
        if ($request->jsonMode) {
            $parameters['response_format'] = ['type' => 'json_object'];
        }

        $response = $this->client->chat()->create($parameters);
        $text = $response->choices[0]->message->content ?? '';
        $usage = $response->usage;

        return new LlmResponse(
            text: $text,
            promptTokens: $usage->promptTokens ?? 0,
            completionTokens: $usage->completionTokens ?? 0,
        );
    }
}
