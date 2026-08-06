<?php

declare(strict_types=1);

namespace AgenticAi\Ch13\PersonalAgent\Llm;

use Anthropic\Client as Sdk;
use Anthropic\RequestOptions;
use Psr\Http\Client\ClientInterface;

/**
 * The edge: the one place that reads the environment and decides which client
 * the orchestrator will talk to.
 *
 * `ANTHROPIC_API_KEY` set → the official SDK, wrapped in {@see SdkLlmClient}
 * and guarded by {@see SafeLlmClient}; unset → {@see OfflineLlmClient}. Two of
 * the seam's three arms are decided here; the third — a key that is set but
 * whose call *fails* — can only be decided at call time, which is why it lives
 * in `SafeLlmClient` rather than in this factory.
 */
final readonly class LlmClientFactory
{
    public const string API_KEY_VAR = 'ANTHROPIC_API_KEY';

    public const string MODEL_VAR = 'ANTHROPIC_MODEL';

    /** The TypeScript original's default model id. */
    public const string DEFAULT_MODEL = 'claude-haiku-4-5';

    /**
     * Retries are off deliberately. The SDK defaults to two attempts with
     * exponential backoff, and the backoff *sleeps inside the call* — which
     * would quietly turn this example's wall-clock budget into a suggestion.
     * A failed call degrades to the scripted trace immediately instead.
     */
    private const int MAX_RETRIES = 0;

    /**
     * @param array<string, string> $env         the environment, read once
     * @param ClientInterface|null  $transporter a PSR-18 client to send through; null lets
     *                                           the SDK discover the installed one. Tests
     *                                           inject a mock socket here, which is what
     *                                           makes the request shape assertable without a
     *                                           network — and means the credentials and base
     *                                           URL under test are the ones production uses
     */
    public function __construct(
        private array $env,
        private ?ClientInterface $transporter = null,
    ) {
    }

    public function make(): LlmClient
    {
        $key = $this->env[self::API_KEY_VAR] ?? '';
        if ($key === '') {
            return new OfflineLlmClient();
        }

        return new SafeLlmClient(new SdkLlmClient($this->sdk($key)), new OfflineLlmClient());
    }

    /** The model id, from the environment, with the TypeScript original's default. */
    public function model(): string
    {
        $model = $this->env[self::MODEL_VAR] ?? '';

        return $model === '' ? self::DEFAULT_MODEL : $model;
    }

    public function sdk(string $apiKey): Sdk
    {
        return new Sdk(
            apiKey: $apiKey,
            requestOptions: RequestOptions::with(
                maxRetries: self::MAX_RETRIES,
                transporter: $this->transporter,
            ),
        );
    }
}
