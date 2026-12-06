<?php

declare(strict_types=1);

namespace AgenticAi\Ch07\ValidationReasoningLoop;

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;

/**
 * Arms two and three of the seam: a real OpenRouter chat completion, and the
 * same null the offline arm returns whenever that call does not work out.
 *
 * The TypeScript original issues a raw `fetch` against
 * `https://openrouter.ai/api/v1/chat/completions`; this mirrors that request
 * 1:1 — same URL, same headers, same `response_format`, same `max_tokens` —
 * using Guzzle, which is already a root dependency of this repository. No
 * provider SDK is involved, and no new dependency is added.
 */
final readonly class OpenRouterLlm implements Llm
{
    public const string URL = 'https://openrouter.ai/api/v1/chat/completions';

    /** Same default as the TypeScript original; override with OPENROUTER_MODEL. */
    public const string DEFAULT_MODEL = '~anthropic/claude-haiku-latest';

    private const int MAX_TOKENS = 600;
    private const float TIMEOUT_SECONDS = 30.0;

    private ClientInterface $http;

    public function __construct(
        private string $apiKey,
        private string $model = self::DEFAULT_MODEL,
        ?ClientInterface $http = null,
    ) {
        $this->http = $http ?? new Client(['timeout' => self::TIMEOUT_SECONDS]);
    }

    public function isLive(): bool
    {
        return true;
    }

    public function completeJson(string $system, string $user): ?string
    {
        try {
            $response = $this->http->request('POST', self::URL, $this->request($system, $user));

            if ($response->getStatusCode() >= 400) {
                return null;
            }

            return $this->extractContent((string) $response->getBody());
        } catch (\Throwable) {
            // Deliberately broad, and the reason is the seam's contract rather
            // than laziness: ANY provider failure must degrade to the offline
            // path. The reasoning loop must never crash — or leak a provider
            // error into its trace — because a model was unreachable.
            return null;
        }
    }

    /**
     * The same request the TypeScript original's `fetch` sends, field for field.
     *
     * @return array<string,mixed>
     */
    private function request(string $system, string $user): array
    {
        return [
            'headers' => [
                'content-type' => 'application/json',
                'authorization' => "Bearer {$this->apiKey}",
            ],
            'json' => [
                'model' => $this->model,
                'messages' => [
                    ['role' => 'system', 'content' => $system],
                    ['role' => 'user', 'content' => $user],
                ],
                'response_format' => ['type' => 'json_object'],
                'max_tokens' => self::MAX_TOKENS,
            ],
            // A non-2xx is data here, not an exception: it means "fall back".
            'http_errors' => false,
        ];
    }

    /** Narrow the untyped provider payload down to the one string we want. */
    private function extractContent(string $body): ?string
    {
        try {
            $decoded = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }

        $content = null;
        if (is_array($decoded) && is_array($decoded['choices'] ?? null)) {
            $first = $decoded['choices'][0] ?? null;
            $message = is_array($first) ? ($first['message'] ?? null) : null;
            $content = is_array($message) ? ($message['content'] ?? null) : null;
        }

        return is_string($content) ? trim($content) : null;
    }
}
