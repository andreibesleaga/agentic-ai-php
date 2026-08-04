<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch05\MemoryData\Integration;

use AgenticAi\Ch05\MemoryData\Agent\OfflineBriefs;
use AgenticAi\Ch05\MemoryData\Llm\LlmFactory;
use AgenticAi\Ch05\MemoryData\Llm\OfflineLlm;
use AgenticAi\Ch05\MemoryData\Llm\OpenAiLlm;
use AgenticAi\Ch05\MemoryData\Llm\PseudoEmbedding;
use AgenticAi\Ch05\MemoryData\Validation\ResearchBrief;
use OpenAI\Responses\Chat\CreateResponse as ChatResponse;
use OpenAI\Responses\Embeddings\CreateResponse as EmbeddingsResponse;
use OpenAI\Testing\ClientFake;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * All three arms of the repo's LLM-seam invariant:
 *
 *   - no key      -> deterministic offline output;
 *   - key present -> real provider call;
 *   - key present but the call fails -> the SAME deterministic output.
 *
 * The third arm is the one worth the most: it is why a rejected key, a rate
 * limit or a schema-violating reply cannot take the demo down.
 *
 * The provider is driven through `openai-php/client`'s own test double —
 * `ClientFake` plus `CreateResponse::fake()` — rather than a hand-written
 * stand-in. The double implements the very `ClientContract` that
 * {@see OpenAiLlm} is typed against, so these tests exercise the real
 * request-building and response-decoding code; a bespoke fake could only ever
 * have exercised its own shape. Queueing a `Throwable` in the response list
 * makes `ClientFake` rethrow it, which is how the failure arms are provoked.
 * No socket is opened and no key is read: the suite is green with every
 * provider variable unset.
 */
final class LlmSeamTest extends TestCase
{
    private OfflineBriefs $briefs;

    protected function setUp(): void
    {
        $this->briefs = new OfflineBriefs();
    }

    #[Test]
    public function the_factory_picks_the_offline_lane_when_no_key_is_set(): void
    {
        $this->withKey(false, function (): void {
            $llm = (new LlmFactory())->make();

            self::assertInstanceOf(OfflineLlm::class, $llm);
            self::assertFalse($llm->isLive());
        });
    }

    #[Test]
    public function the_factory_picks_the_live_lane_when_a_key_is_set(): void
    {
        $this->withKey('sk-test', function (): void {
            $llm = (new LlmFactory())->make();

            self::assertInstanceOf(OpenAiLlm::class, $llm);
            self::assertTrue($llm->isLive());
        });
    }

    #[Test]
    public function an_empty_key_counts_as_no_key(): void
    {
        $this->withKey('', function (): void {
            self::assertInstanceOf(OfflineLlm::class, (new LlmFactory())->make());
        });
    }

    #[Test]
    public function the_live_lane_returns_the_model_reply_when_it_validates(): void
    {
        $client = new ClientFake([$this->chatReply($this->briefJson(), totalTokens: 42)]);

        $generated = (new OpenAiLlm($client, new OfflineLlm()))
            ->generateBrief('prompt', $this->briefs->for('unused'));

        self::assertTrue($generated->live);
        self::assertSame('Live Topic', $generated->brief->topic);
        self::assertSame(42, $generated->totalTokens);
    }

    #[Test]
    public function the_live_lane_constrains_the_decoder_with_the_strict_schema(): void
    {
        // The schema does not just check the reply, it goes out *with the
        // request* — that is the half `generateObject` hides in the TypeScript
        // original, and it is why the reply usually validates first time.
        $client = new ClientFake([$this->chatReply($this->briefJson())]);

        (new OpenAiLlm($client, new OfflineLlm()))->generateBrief('a prompt', $this->briefs->for('x'));

        /** @param array<string, mixed> $parameters */
        $client->chat()->assertSent(function (string $method, array $parameters): bool {
            self::assertSame('create', $method);
            self::assertSame(OpenAiLlm::DEFAULT_CHAT_MODEL, $parameters['model']);
            self::assertSame('a prompt', $parameters['messages'][1]['content']);
            self::assertTrue($parameters['response_format']['json_schema']['strict']);
            self::assertSame('ResearchBrief', $parameters['response_format']['json_schema']['name']);

            return true;
        });
    }

    #[Test]
    public function the_live_lane_falls_back_when_the_provider_throws(): void
    {
        $client = new ClientFake([new \RuntimeException('429 rate limited')]);
        $fallback = $this->briefs->for('vector databases and semantic search');

        $generated = (new OpenAiLlm($client, new OfflineLlm()))->generateBrief('prompt', $fallback);

        self::assertFalse($generated->live);
        self::assertSame($fallback, $generated->brief);
        self::assertSame(0, $generated->totalTokens);
    }

    #[Test]
    public function the_fallback_brief_never_leaks_the_provider_error_text(): void
    {
        // Arm three has to be *invisible* to the reader: the demo keeps going
        // and the provider's vocabulary stays out of the user-facing output.
        $client = new ClientFake([new \RuntimeException('401 Incorrect API key provided: sk-secret')]);
        $fallback = $this->briefs->for('vector databases and semantic search');

        $generated = (new OpenAiLlm($client, new OfflineLlm()))->generateBrief('prompt', $fallback);

        self::assertStringNotContainsString('sk-secret', $this->briefText($generated->brief));
        self::assertStringNotContainsString('401', $this->briefText($generated->brief));
    }

    #[Test]
    public function the_live_lane_falls_back_when_the_reply_violates_the_schema(): void
    {
        $client = new ClientFake([$this->chatReply('{"topic": ""}')]);
        $fallback = $this->briefs->for('schema validation in LLM pipelines');

        $generated = (new OpenAiLlm($client, new OfflineLlm()))->generateBrief('prompt', $fallback);

        self::assertFalse($generated->live);
        self::assertSame($fallback, $generated->brief);
    }

    #[Test]
    public function the_live_lane_falls_back_when_the_reply_is_not_json_at_all(): void
    {
        $client = new ClientFake([$this->chatReply('Sure! Here you go.')]);
        $fallback = $this->briefs->for('knowledge graphs for agentic reasoning');

        self::assertFalse((new OpenAiLlm($client, new OfflineLlm()))->generateBrief('p', $fallback)->live);
    }

    #[Test]
    public function the_live_lane_returns_the_provider_embedding(): void
    {
        $client = new ClientFake([$this->embeddingReply([0.5, -0.5])]);

        self::assertSame([0.5, -0.5], (new OpenAiLlm($client, new OfflineLlm()))->embed('text'));

        /** @param array<string, mixed> $parameters */
        $client->embeddings()->assertSent(function (string $method, array $parameters): bool {
            self::assertSame('create', $method);
            self::assertSame(OpenAiLlm::DEFAULT_EMBEDDING_MODEL, $parameters['model']);
            self::assertSame('text', $parameters['input']);

            return true;
        });
    }

    #[Test]
    public function the_embedding_call_falls_back_to_the_deterministic_vector_on_failure(): void
    {
        $client = new ClientFake([new \RuntimeException('connection reset')]);
        $offline = new OfflineLlm();

        $vector = (new OpenAiLlm($client, $offline))->embed('hybrid memory scoring');

        self::assertSame($offline->embed('hybrid memory scoring'), $vector);
        // …and that vector is the hashing-trick stand-in, not an empty array.
        self::assertSame((new PseudoEmbedding())->vectorFor('hybrid memory scoring'), $vector);
    }

    #[Test]
    public function the_offline_lane_hands_back_the_callers_fallback_untouched(): void
    {
        $fallback = $this->briefs->for('vector databases and semantic search');

        $generated = (new OfflineLlm())->generateBrief('ignored', $fallback);

        self::assertSame($fallback, $generated->brief);
        self::assertSame(0, $generated->totalTokens);
        self::assertFalse($generated->live);
    }

    /** A chat completion whose single choice carries `$content`. */
    private function chatReply(string $content, int $totalTokens = 21): ChatResponse
    {
        // `fake()` deep-merges the override into the SDK's own fixture, so
        // only the fields this example reads need spelling out.
        return ChatResponse::fake([
            'choices' => [['message' => ['content' => $content]]],
            'usage' => ['total_tokens' => $totalTokens],
        ]);
    }

    /** @param list<float> $vector */
    private function embeddingReply(array $vector): EmbeddingsResponse
    {
        return EmbeddingsResponse::fake(['data' => [['embedding' => $vector]]]);
    }

    private function briefJson(): string
    {
        $encoded = json_encode([
            'topic' => 'Live Topic',
            'summary' => 'A summary long enough to clear the ten-character floor.',
            'keyPoints' => ['first finding'],
            'category' => 'technology',
            'confidenceScore' => 0.9,
            'relatedTopics' => [],
        ]);
        self::assertIsString($encoded);

        return $encoded;
    }

    /** Every human-readable field of a brief, flattened for the leak check. */
    private function briefText(ResearchBrief $brief): string
    {
        return implode(' ', [
            $brief->topic,
            $brief->summary,
            implode(' ', $brief->keyPoints),
            implode(' ', $brief->classification->relatedTopics),
        ]);
    }

    /** Run `$body` with OPENAI_API_KEY set to `$key`, or unset when `false`. */
    private function withKey(string|false $key, callable $body): void
    {
        $previous = getenv('OPENAI_API_KEY');
        $key === false ? putenv('OPENAI_API_KEY') : putenv("OPENAI_API_KEY={$key}");

        try {
            $body();
        } finally {
            $previous === false ? putenv('OPENAI_API_KEY') : putenv("OPENAI_API_KEY={$previous}");
        }
    }
}
