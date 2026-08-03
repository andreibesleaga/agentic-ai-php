<?php

declare(strict_types=1);

namespace AgenticAi\Ch14\ObservableAgent;

use AgenticAi\Ch14\ObservableAgent\Loop\AgentClient;
use AgenticAi\Ch14\ObservableAgent\Loop\OfflineAgentClient;
use AgenticAi\Ch14\ObservableAgent\Loop\OpenRouterAgentClient;
use AgenticAi\Ch14\ObservableAgent\Verification\VerifierClient;
use AgenticAi\Ch14\ObservableAgent\Verification\VerifierClientFactory;

/**
 * Builds the two client stacks. **They share nothing but an API key.**
 *
 *   loop     -> openai-php/client -> OpenRouter's OpenAI-shaped surface
 *   verifier -> vendored AnthropicClient over Guzzle/PSR-18
 *            -> OpenRouter's Anthropic-shaped surface
 *
 * Both fall back to their deterministic offline counterpart when the key is
 * missing — which is why the whole example, and the whole suite, is green with
 * no credentials at all.
 */
final class ClientFactory
{
    private readonly VerifierClientFactory $verifiers;

    public function __construct(private readonly Config $config = new Config())
    {
        $this->verifiers = new VerifierClientFactory($this->config);
    }

    public function agentClient(): AgentClient
    {
        $key = $this->config->apiKey();
        $offline = new OfflineAgentClient();
        if ($key === null) {
            return $offline;
        }

        // The same OpenRouter configuration ch03 and ch10 use: the OpenAI SDK
        // pointed at an OpenAI-compatible gateway with one `withBaseUri` call.
        $sdk = \OpenAI::factory()
            ->withApiKey($key)
            ->withBaseUri(Config::OPENROUTER_BASE_URL)
            ->make();

        return new OpenRouterAgentClient($sdk, $offline);
    }

    public function verifierClient(): VerifierClient
    {
        return $this->verifiers->make();
    }
}
