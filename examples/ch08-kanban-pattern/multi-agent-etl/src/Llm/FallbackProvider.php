<?php

declare(strict_types=1);

namespace AgenticAi\Ch08\MultiAgentEtl\Llm;

use Generator;
use NeuronAI\Chat\Messages\Message;
use NeuronAI\HttpClient\HttpClientInterface;
use NeuronAI\Providers\AIProviderInterface;
use NeuronAI\Providers\MessageMapperInterface;
use NeuronAI\Providers\ToolMapperInterface;
use Throwable;

/**
 * The third arm of the offline-fallback seam.
 *
 * Arm 1 — no key: the pipeline is built on {@see FixtureProvider} alone.
 * Arm 2 — key set: calls go to OpenAI.
 * Arm 3 — key set but the call fails: this decorator returns *exactly* what arm 1
 * would have returned. A rate limit, an expired key or an OpenAI outage degrades
 * the demo to its deterministic output instead of taking the board down with a
 * stack trace, and the provider's error text never reaches the user's console.
 *
 * The `catch (Throwable)` below is deliberately broad and is the only such catch
 * in this example: it is the fallback contract, not a swallowed bug. Anything the
 * fallback itself throws propagates normally.
 */
final class FallbackProvider implements AIProviderInterface
{
    public function __construct(
        private readonly AIProviderInterface $primary,
        private readonly AIProviderInterface $fallback,
    ) {
    }

    public function chat(Message ...$messages): Message
    {
        try {
            return $this->primary->chat(...$messages);
        } catch (Throwable) {
            return $this->fallback->chat(...$messages);
        }
    }

    /**
     * @return Generator<int, mixed, mixed, Message>
     */
    public function stream(Message ...$messages): Generator
    {
        try {
            return yield from $this->primary->stream(...$messages);
        } catch (Throwable) {
            // Chunks already yielded stay yielded; the caller receives a complete
            // deterministic message either way. The pipeline itself never streams.
            return yield from $this->fallback->stream(...$messages);
        }
    }

    /**
     * @param Message|Message[] $messages
     * @param array<string, mixed> $response_schema
     */
    public function structured(array|Message $messages, string $class, array $response_schema): Message
    {
        try {
            return $this->primary->structured($messages, $class, $response_schema);
        } catch (Throwable) {
            return $this->fallback->structured($messages, $class, $response_schema);
        }
    }

    public function systemPrompt(?string $prompt): AIProviderInterface
    {
        $this->primary->systemPrompt($prompt);
        $this->fallback->systemPrompt($prompt);

        return $this;
    }

    public function setTools(array $tools): AIProviderInterface
    {
        $this->primary->setTools($tools);
        $this->fallback->setTools($tools);

        return $this;
    }

    public function setHttpClient(HttpClientInterface $client): AIProviderInterface
    {
        $this->primary->setHttpClient($client);

        return $this;
    }

    public function messageMapper(): MessageMapperInterface
    {
        return $this->primary->messageMapper();
    }

    public function toolPayloadMapper(): ToolMapperInterface
    {
        return $this->primary->toolPayloadMapper();
    }
}
