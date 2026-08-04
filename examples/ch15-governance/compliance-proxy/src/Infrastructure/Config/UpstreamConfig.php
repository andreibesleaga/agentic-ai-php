<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Infrastructure\Config;

/**
 * Where the proxy forwards to, and the credential it forwards with.
 *
 * The key lives here and nowhere else: an agent authenticates to the *proxy*
 * with its own short-lived token and never sees the provider key. That
 * separation is half the reason to run a proxy at all — revoking one agent is a
 * token change, not a key rotation across every caller.
 */
final readonly class UpstreamConfig
{
    private const string CHAT_COMPLETIONS_SUFFIX = '/chat/completions';
    private const string V1_SUFFIX = '/v1';

    public function __construct(
        public string $url,
        public string $apiKey,
    ) {
    }

    /**
     * Accepts `https://host`, `https://host/api/v1`, or a full completions URL.
     *
     * The TypeScript original does the same normalisation so that switching
     * between OpenAI and OpenRouter is a one-line env change.
     */
    public function chatCompletionsUrl(): string
    {
        $parts = parse_url($this->url);
        $path = rtrim(is_array($parts) && is_string($parts['path'] ?? null) ? $parts['path'] : '', '/');

        if (str_ends_with($path, self::CHAT_COMPLETIONS_SUFFIX)) {
            return $this->withPath($path);
        }
        if (str_ends_with($path, self::V1_SUFFIX)) {
            return $this->withPath($path . self::CHAT_COMPLETIONS_SUFFIX);
        }

        $joined = preg_replace('#/+#', '/', $path . self::V1_SUFFIX . self::CHAT_COMPLETIONS_SUFFIX);

        return $this->withPath($joined ?? self::V1_SUFFIX . self::CHAT_COMPLETIONS_SUFFIX);
    }

    /** `https://api.openai.com` → `openai`; used for the `X-AI-Provider` header. */
    public function providerName(): string
    {
        $host = parse_url($this->url, PHP_URL_HOST);
        $hostname = is_string($host) ? $host : '';
        $withoutApi = preg_replace('#^api\.#', '', $hostname) ?? $hostname;

        return preg_replace('#\.(com|ai|io|org)$#', '', $withoutApi) ?? $withoutApi;
    }

    public function scheme(): string
    {
        $scheme = parse_url($this->url, PHP_URL_SCHEME);

        return is_string($scheme) ? $scheme : '';
    }

    public function host(): string
    {
        $host = parse_url($this->url, PHP_URL_HOST);

        return is_string($host) ? $host : '';
    }

    private function withPath(string $path): string
    {
        $parts = parse_url($this->url);
        if (!is_array($parts)) {
            return $this->url;
        }

        $port = isset($parts['port']) ? ':' . $parts['port'] : '';
        $query = isset($parts['query']) && is_string($parts['query']) ? '?' . $parts['query'] : '';

        return $this->scheme() . '://' . $this->host() . $port . $path . $query;
    }
}
