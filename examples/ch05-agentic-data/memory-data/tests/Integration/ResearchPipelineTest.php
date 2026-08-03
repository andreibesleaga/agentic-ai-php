<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch05\MemoryData\Integration;

use AgenticAi\Ch05\MemoryData\Agent\ResearchAgent;
use AgenticAi\Ch05\MemoryData\FixedClock;
use AgenticAi\Ch05\MemoryData\Ingestion\ContentType;
use AgenticAi\Tests\Ch05\MemoryData\Support\Pipeline;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The three patterns wired together, run against a frozen clock and the
 * offline lane — so every number below is exact, including the ones the
 * TypeScript original takes from `Date.now()`.
 */
final class ResearchPipelineTest extends TestCase
{
    public const float T0 = 1_700_000_000_000.0;

    private const string TOPIC = 'vector databases and semantic search';

    private ResearchAgent $agent;

    protected function setUp(): void
    {
        $this->agent = (new Pipeline(new FixedClock(self::T0)))->agent();
    }

    #[Test]
    public function it_normalises_the_topic_into_the_ingestion_contract(): void
    {
        $ingestion = $this->agent->research(self::TOPIC)->ingestion;

        self::assertSame('topic:vector-databases-and-semantic-search', $ingestion->source->id);
        self::assertSame(ContentType::Generated, $ingestion->source->contentType);
        self::assertSame(self::T0, $ingestion->extractionTimestamp);
        self::assertSame(['topic' => self::TOPIC, 'pipelineStep' => 'ingestion'], $ingestion->metadata);
        self::assertStringStartsWith('# Research Topic: ', $ingestion->rawMarkdown);
    }

    #[Test]
    public function every_ingestion_backend_returns_the_same_shape(): void
    {
        // §5.2's whole claim: nothing downstream can tell which backend ran.
        $ingestion = $this->agent->research('anything at all')->ingestion;

        self::assertSame('topic:anything-at-all', $ingestion->source->id);
        self::assertNull($ingestion->source->confidenceScore);
    }

    #[Test]
    public function it_uses_the_canned_brief_for_a_known_topic(): void
    {
        $result = $this->agent->research(self::TOPIC);

        self::assertFalse($result->generated->live);
        self::assertSame(self::TOPIC, $result->brief()->topic);
        self::assertSame(0.82, $result->brief()->classification->confidenceScore);
    }

    #[Test]
    public function it_falls_back_to_a_template_brief_for_an_unknown_topic(): void
    {
        $result = $this->agent->research('the mating habits of the common wombat');

        self::assertSame('the mating habits of the common wombat', $result->brief()->topic);
        self::assertStringContainsString('Offline brief for', $result->brief()->summary);
        self::assertCount(3, $result->brief()->keyPoints);
    }

    #[Test]
    public function it_embeds_the_summary_deterministically(): void
    {
        $first = $this->agent->research(self::TOPIC)->embedding;
        $second = $this->agent->research(self::TOPIC)->embedding;

        self::assertSame($first, $second);
        self::assertCount(1536, $first);
    }

    #[Test]
    public function the_prompt_matches_the_typescript_original(): void
    {
        self::assertSame(
            'You are a research assistant. Produce a concise, accurate research brief about the '
            . 'following topic: "vector databases and semantic search". Be factual and specific.',
            $this->agent->prompt(self::TOPIC),
        );
    }
}
