<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch05\MemoryData\E2E;

use AgenticAi\Ch05\MemoryData\Agent\OfflineBriefs;
use AgenticAi\Ch05\MemoryData\Llm\Llm;
use AgenticAi\Ch05\MemoryData\Llm\LlmFactory;
use AgenticAi\Ch05\MemoryData\Llm\PseudoEmbedding;
use AgenticAi\Ch05\MemoryData\Memory\CosineSimilarity;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Live smoke test: one real structured generation and one real embedding
 * against OpenAI, asserting only shape — never content.
 *
 * Skipped cleanly unless both RUN_LIVE_TESTS=1 and OPENAI_API_KEY are set, and
 * never run by the default keyless `ch05` suite, which excludes the `live`
 * group (see phpunit.xml).
 */
#[Group('live')]
final class SmokeTest extends TestCase
{
    #[Test]
    public function it_generates_a_validated_brief_from_the_real_model(): void
    {
        $llm = $this->requireLive();
        $fallback = (new OfflineBriefs())->for('vector databases and semantic search');

        $generated = $llm->generateBrief(
            'You are a research assistant. Produce a concise, accurate research brief about the '
            . 'following topic: "vector databases and semantic search". Be factual and specific.',
            $fallback,
        );

        self::assertTrue($generated->live, 'the live call fell back — check the key and the model id');
        self::assertNotSame('', $generated->brief->topic);
        self::assertGreaterThanOrEqual(1, count($generated->brief->keyPoints));
        self::assertGreaterThanOrEqual(0.0, $generated->brief->classification->confidenceScore);
    }

    #[Test]
    public function it_returns_a_real_embedding_of_the_expected_width(): void
    {
        $vector = $this->requireLive()->embed('hybrid memory scoring with recency decay');

        self::assertCount(PseudoEmbedding::DIMENSIONS, $vector);
        self::assertEqualsWithDelta(1.0, (new CosineSimilarity())->between($vector, $vector), 1e-6);
    }

    private function requireLive(): Llm
    {
        $runLive = getenv('RUN_LIVE_TESTS');
        $apiKey = getenv('OPENAI_API_KEY');

        if ($runLive !== '1' || $apiKey === false || $apiKey === '') {
            self::markTestSkipped('Set RUN_LIVE_TESTS=1 and OPENAI_API_KEY to run this live smoke test.');
        }

        return (new LlmFactory())->make();
    }
}
