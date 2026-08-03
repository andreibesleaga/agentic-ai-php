<?php

declare(strict_types=1);

namespace AgenticAi\Ch05\MemoryData\Llm;

use AgenticAi\Ch05\MemoryData\Validation\ResearchBrief;
use AgenticAi\Ch05\MemoryData\Validation\ResearchBriefSchema;
use AgenticAi\Ch05\MemoryData\Validation\ResearchBriefValidator;
use OpenAI\Contracts\ClientContract;

/**
 * The live lane: `openai-php/client` for both touchpoints.
 *
 * `generateBrief()` is the port of the Vercel AI SDK's `generateObject`. There
 * is no PHP equivalent of that helper, so the two halves it hides are written
 * out: the schema goes onto the request as `response_format.json_schema`
 * (constraining the decoder), and the reply is decoded and pushed through
 * {@see ResearchBriefValidator} (checking the result). Constrain *and* check —
 * a model that is merely asked nicely will eventually answer otherwise, and
 * the whole point of the chapter is that the boundary, not the prompt, is what
 * makes that safe.
 *
 * Both methods degrade to `$fallback` on any provider failure. That is the
 * third arm of the repo's LLM-seam invariant, and it is the one place in this
 * example where catching `\Throwable` is correct rather than lazy: a rejected
 * key, a 429, a truncated body and a schema-violating reply are all "no usable
 * answer", and the demo's job is to keep running rather than to re-raise the
 * provider's vocabulary at the reader.
 *
 * The client is constructor-injected as `ClientContract`, so the tests drive
 * it with the SDK's own `ClientFake` and never open a socket.
 */
final class OpenAiLlm implements Llm
{
    public const string DEFAULT_CHAT_MODEL = 'gpt-4o-mini';

    public const string DEFAULT_EMBEDDING_MODEL = 'text-embedding-3-small';

    private const string SYSTEM_PROMPT =
        'You are a research assistant. Reply with JSON matching the provided schema.';

    private readonly ResearchBriefSchema $schema;

    private readonly ResearchBriefValidator $validator;

    public function __construct(
        private readonly ClientContract $client,
        private readonly Llm $fallback,
        private readonly string $chatModel = self::DEFAULT_CHAT_MODEL,
        private readonly string $embeddingModel = self::DEFAULT_EMBEDDING_MODEL,
    ) {
        $this->schema = new ResearchBriefSchema();
        $this->validator = new ResearchBriefValidator($this->schema);
    }

    public function isLive(): bool
    {
        return true;
    }

    public function embed(string $text): array
    {
        try {
            $response = $this->client->embeddings()->create([
                'model' => $this->embeddingModel,
                'input' => $text,
            ]);

            return array_values(array_map(floatval(...), $response->embeddings[0]->embedding));
        } catch (\Throwable) {
            // Third arm of the seam: a provider hiccup must not break the demo.
            return $this->fallback->embed($text);
        }
    }

    public function generateBrief(string $prompt, ResearchBrief $fallback): GeneratedBrief
    {
        try {
            return $this->callAndValidate($prompt);
        } catch (\Throwable) {
            // Also catches ValidationException and JsonException: a reply that
            // does not match the schema is "no usable answer" just as much as
            // a 500 is.
            return $this->fallback->generateBrief($prompt, $fallback);
        }
    }

    private function callAndValidate(string $prompt): GeneratedBrief
    {
        $response = $this->client->chat()->create([
            'model' => $this->chatModel,
            'messages' => [
                ['role' => 'system', 'content' => self::SYSTEM_PROMPT],
                ['role' => 'user', 'content' => $prompt],
            ],
            'response_format' => [
                'type' => 'json_schema',
                'json_schema' => $this->schema->jsonSchema(),
            ],
        ]);

        /** @var mixed $decoded */
        $decoded = json_decode($response->choices[0]->message->content ?? '', true, 512, JSON_THROW_ON_ERROR);

        // Some OpenAI-compatible gateways omit `usage` entirely; a missing
        // token count is not a reason to discard a perfectly good brief.
        $usage = $response->usage;

        return new GeneratedBrief(
            brief: $this->validator->validate($decoded),
            totalTokens: $usage === null ? 0 : $usage->totalTokens,
            live: true,
        );
    }
}
