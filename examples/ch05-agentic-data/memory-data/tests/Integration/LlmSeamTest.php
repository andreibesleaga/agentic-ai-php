<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch05\MemoryData\Integration;

use AgenticAi\Ch05\MemoryData\Agent\OfflineBriefs;
use AgenticAi\Ch05\MemoryData\Llm\LlmFactory;
use AgenticAi\Ch05\MemoryData\Llm\OfflineLlm;
use AgenticAi\Ch05\MemoryData\Llm\OpenAiLlm;
use AgenticAi\Tests\Ch05\MemoryData\Support\FakeOpenAiApi;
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
        $api = new FakeOpenAiApi($this->briefJson());

        $generated = (new OpenAiLlm($api, new OfflineLlm()))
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
        $api = new FakeOpenAiApi($this->briefJson());

        (new OpenAiLlm($api, new OfflineLlm()))->generateBrief('a prompt', $this->briefs->for('x'));

        self::assertSame('gpt-4o-mini', $api->lastModel);
        self::assertSame('a prompt', $api->lastPrompt);
        self::assertNotNull($api->lastSchema);
        self::assertTrue($api->lastSchema['strict']);
        self::assertSame('ResearchBrief', $api->lastSchema['name']);
    }

    #[Test]
    public function the_live_lane_falls_back_when_the_provider_throws(): void
    {
        $api = new FakeOpenAiApi(failure: new \RuntimeException('429 rate limited'));
        $fallback = $this->briefs->for('vector databases and semantic search');

        $generated = (new OpenAiLlm($api, new OfflineLlm()))->generateBrief('prompt', $fallback);

        self::assertFalse($generated->live);
        self::assertSame($fallback, $generated->brief);
        self::assertSame(0, $generated->totalTokens);
    }

    #[Test]
    public function the_live_lane_falls_back_when_the_reply_violates_the_schema(): void
    {
        $api = new FakeOpenAiApi('{"topic": ""}');
        $fallback = $this->briefs->for('schema validation in LLM pipelines');

        $generated = (new OpenAiLlm($api, new OfflineLlm()))->generateBrief('prompt', $fallback);

        self::assertFalse($generated->live);
        self::assertSame($fallback, $generated->brief);
    }

    #[Test]
    public function the_live_lane_falls_back_when_the_reply_is_not_json_at_all(): void
    {
        $api = new FakeOpenAiApi('Sure! Here you go.');
        $fallback = $this->briefs->for('knowledge graphs for agentic reasoning');

        self::assertFalse((new OpenAiLlm($api, new OfflineLlm()))->generateBrief('p', $fallback)->live);
    }

    #[Test]
    public function the_live_lane_returns_the_provider_embedding(): void
    {
        $api = new FakeOpenAiApi(embedding: [0.5, -0.5]);

        $llm = new OpenAiLlm($api, new OfflineLlm());

        self::assertSame([0.5, -0.5], $llm->embed('text'));
        self::assertSame('text-embedding-3-small', $api->lastModel);
    }

    #[Test]
    public function the_embedding_call_falls_back_to_the_deterministic_vector_on_failure(): void
    {
        $api = new FakeOpenAiApi(failure: new \RuntimeException('connection reset'));
        $offline = new OfflineLlm();

        $vector = (new OpenAiLlm($api, $offline))->embed('hybrid memory scoring');

        self::assertSame($offline->embed('hybrid memory scoring'), $vector);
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
