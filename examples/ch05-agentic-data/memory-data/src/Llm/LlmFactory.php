<?php

declare(strict_types=1);

namespace AgenticAi\Ch05\MemoryData\Llm;

use OpenAI\Contracts\ClientContract;

/**
 * The selection point — the one call that makes offline and live the same code
 * everywhere else.
 *
 * Environment is read here and nowhere else, which is what keeps the vault,
 * the validators and the agent free of `getenv()`.
 */
final class LlmFactory
{
    public function make(): Llm
    {
        $key = $this->env('OPENAI_API_KEY');
        if ($key === null) {
            return new OfflineLlm();
        }

        return new OpenAiLlm(
            client: $this->client($key),
            fallback: new OfflineLlm(),
            chatModel: $this->env('OPENAI_MODEL') ?? OpenAiLlm::DEFAULT_CHAT_MODEL,
            embeddingModel: $this->env('OPENAI_EMBEDDING_MODEL') ?? OpenAiLlm::DEFAULT_EMBEDDING_MODEL,
        );
    }

    private function client(string $apiKey): ClientContract
    {
        return \OpenAI::factory()->withApiKey($apiKey)->make();
    }

    private function env(string $name): ?string
    {
        $value = getenv($name);

        return ($value === false || $value === '') ? null : $value;
    }
}
