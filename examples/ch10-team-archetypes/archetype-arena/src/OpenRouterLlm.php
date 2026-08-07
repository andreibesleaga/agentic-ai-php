<?php

declare(strict_types=1);

namespace AgenticAi\Ch10\ArchetypeArena;

use OpenAI\Client;
use OpenAI\Factory as OpenAiFactory;

/**
 * Live LLM: `openai-php/client` pointed at OpenRouter's OpenAI-compatible API.
 * Mirrors TS `OpenRouterLlm` (llm.ts). Uses the `openai-php/client` package
 * already vendored at the repo root — no new dependency (§C.0 of the plan).
 */
final readonly class OpenRouterLlm implements Llm
{
    public const string BASE_URL = 'https://openrouter.ai/api/v1';

    private Client $client;

    public function __construct(string $apiKey)
    {
        $this->client = (new OpenAiFactory())
            ->withApiKey($apiKey)
            ->withBaseUri(self::BASE_URL)
            ->make();
    }

    public function isLive(): bool
    {
        return true;
    }

    public function complete(LlmRequest $request): LlmResponse
    {
        $params = [
            'model' => $request->model ?? Models::default(),
            'max_tokens' => 1024,
            'messages' => [
                ['role' => 'system', 'content' => $request->system],
                ['role' => 'user', 'content' => $request->user],
            ],
        ];
        if ($request->json) {
            $params['response_format'] = ['type' => 'json_object'];
        }

        $response = $this->client->chat()->create($params);
        $content = $response->choices[0]->message->content ?? '';
        $usage = $response->usage;

        return new LlmResponse(
            $content,
            new Usage(
                $usage->promptTokens ?? 0,
                $usage->completionTokens ?? 0,
            ),
        );
    }
}
