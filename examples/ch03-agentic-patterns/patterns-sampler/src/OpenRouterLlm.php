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
            ->withBaseUri(self::baseUri())
            ->make();
    }

    /** `OPENROUTER_BASE_URL` when set and not empty, else the OpenRouter address. Only https, or http to this machine. */
    public static function baseUri(): string
    {
        $value = getenv('OPENROUTER_BASE_URL');

        return is_string($value) && $value !== '' ? self::checked($value) : self::BASE_URI;
    }

    private static function checked(string $url): string
    {
        $parts = parse_url($url);
        $scheme = is_array($parts) ? ($parts['scheme'] ?? '') : '';
        $host = is_array($parts) ? ($parts['host'] ?? '') : '';
        if ($scheme === 'https' || ($scheme === 'http' && in_array($host, ['localhost', '127.0.0.1', '[::1]'], true))) {
            return $url;
        }

        throw new \InvalidArgumentException('OPENROUTER_BASE_URL must use https, or http to localhost only');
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
