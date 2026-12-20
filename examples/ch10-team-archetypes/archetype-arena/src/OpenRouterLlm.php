<?php

declare(strict_types=1);

namespace AgenticAi\Ch10\ArchetypeArena;

use OpenAI\Client;
use OpenAI\Factory as OpenAiFactory;

/**
 * Live LLM: `openai-php/client` pointed at OpenRouter's OpenAI-compatible API.
 * Mirrors TS `OpenRouterLlm` (llm.ts). Uses the `openai-php/client` package
 * already vendored at the repo root — no new dependency.
 */
final readonly class OpenRouterLlm implements Llm
{
    public const string BASE_URL = 'https://openrouter.ai/api/v1';

    private Client $client;

    public function __construct(string $apiKey)
    {
        $this->client = (new OpenAiFactory())
            ->withApiKey($apiKey)
            ->withBaseUri(self::baseUrl())
            ->make();
    }

    /** `OPENROUTER_BASE_URL` when set and not empty, else the OpenRouter address. Only https, or http to this machine. */
    public static function baseUrl(): string
    {
        $value = getenv('OPENROUTER_BASE_URL');
        if (!is_string($value) || $value === '') {
            $value = $_ENV['OPENROUTER_BASE_URL'] ?? $_SERVER['OPENROUTER_BASE_URL'] ?? null;
        }

        return is_string($value) && $value !== '' ? self::checked($value) : self::BASE_URL;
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
