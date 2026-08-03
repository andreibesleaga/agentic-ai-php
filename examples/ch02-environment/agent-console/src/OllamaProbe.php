<?php

declare(strict_types=1);

namespace AgenticAi\Ch02\AgentConsole;

/**
 * Best-effort GET against a local Ollama daemon's `/api/tags` endpoint.
 *
 * Deliberately written against PHP's stream wrappers rather than an HTTP client
 * package: this example is meant to run with nothing but the Composer
 * autoloader (see the README's dependency note), and `/api/tags` is a plain
 * unauthenticated GET.
 *
 * A reader building a real Ollama integration should reach for
 * `ArdaGnsrn/ollama-php` instead of this — it wraps the whole API rather than
 * one liveness endpoint. Twelve lines is the right size for a liveness check;
 * it is not the right size for a client.
 */
final readonly class OllamaProbe implements ConnectivityProbe
{
    /** Short on purpose: the console must stay snappy when nothing is listening. */
    public const float DEFAULT_TIMEOUT_SECONDS = 0.5;

    public function __construct(
        private float $timeoutSeconds = self::DEFAULT_TIMEOUT_SECONDS,
    ) {
    }

    public function isReachable(string $host): bool
    {
        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => $this->timeoutSeconds,
                // Report a 404/500 as "something answered" rather than as a failure:
                // the question is whether a daemon is there, not whether it is healthy.
                'ignore_errors' => true,
            ],
        ]);

        // `@` because a refused connection is the expected answer on most
        // machines, and a PHP warning is not how this console reports it.
        $stream = @fopen(rtrim($host, '/') . '/api/tags', 'r', false, $context);
        if ($stream === false) {
            return false;
        }
        fclose($stream);

        return true;
    }
}
