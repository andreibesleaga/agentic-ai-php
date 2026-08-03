<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch05\MemoryData\Unit;

use AgenticAi\Ch05\MemoryData\Validation\Category;
use AgenticAi\Ch05\MemoryData\Validation\ResearchBriefValidator;
use AgenticAi\Ch05\MemoryData\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Case-for-case port of the TypeScript `describe('ResearchBriefSchema (Zod)')`
 * block, plus the cases PHP's looser runtime makes worth pinning.
 */
final class ResearchBriefValidatorTest extends TestCase
{
    private ResearchBriefValidator $validator;

    protected function setUp(): void
    {
        $this->validator = new ResearchBriefValidator();
    }

    #[Test]
    public function it_parses_a_valid_research_brief(): void
    {
        $brief = $this->validator->validate($this->valid());

        self::assertSame('Vector Databases', $brief->topic);
        self::assertSame(Category::Technology, $brief->classification->category);
        self::assertSame(0.92, $brief->classification->confidenceScore);
        self::assertCount(2, $brief->keyPoints);
    }

    #[Test]
    public function it_applies_an_empty_default_for_related_topics_when_omitted(): void
    {
        $brief = $this->validator->validate($this->valid());

        self::assertSame([], $brief->classification->relatedTopics);
    }

    #[Test]
    public function it_keeps_related_topics_when_supplied(): void
    {
        $brief = $this->validator->validate($this->valid(['relatedTopics' => ['pgvector', 'HNSW']]));

        self::assertSame(['pgvector', 'HNSW'], $brief->classification->relatedTopics);
    }

    #[Test]
    public function it_accepts_an_integer_confidence_score(): void
    {
        // JSON has one number type; a model that answers `1` rather than `1.0`
        // is not making a mistake, so the boundary must not reject it.
        $brief = $this->validator->validate($this->valid(['confidenceScore' => 1]));

        self::assertSame(1.0, $brief->classification->confidenceScore);
    }

    #[Test]
    public function it_throws_a_human_readable_error_for_invalid_llm_output(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessageMatches('/LLM output validation failed/');

        $this->validator->validate([
            'topic' => '',
            'summary' => 'x',
            'keyPoints' => [],
            'category' => 'tech',
            'confidenceScore' => 1.5,
        ]);
    }

    #[Test]
    public function it_lists_every_violated_field_so_the_model_can_self_correct(): void
    {
        try {
            $this->validator->validate($this->valid(['topic' => '', 'confidenceScore' => 1.5]));
            self::fail('expected a ValidationException');
        } catch (ValidationException $e) {
            self::assertStringContainsString('topic: expected at least 1 characters', $e->getMessage());
            self::assertStringContainsString('confidenceScore: expected a number between 0 and 1', $e->getMessage());
            self::assertStringContainsString(' | ', $e->getMessage());
        }
    }

    /**
     * @param array<string, mixed> $override
     */
    #[Test]
    #[DataProvider('rejectedPayloads')]
    public function it_rejects_malformed_briefs(array $override): void
    {
        $this->expectException(ValidationException::class);

        $this->validator->validate($this->valid($override));
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function rejectedPayloads(): array
    {
        return [
            'confidenceScore above 1' => [['confidenceScore' => 1.5]],
            'confidenceScore below 0' => [['confidenceScore' => -0.1]],
            'confidenceScore as bool' => [['confidenceScore' => true]],
            'confidenceScore as string' => [['confidenceScore' => '0.92']],
            'unknown category' => [['category' => 'finance']],
            'summary under 10 chars' => [['summary' => 'Short']],
            'empty topic' => [['topic' => '']],
            'no key points' => [['keyPoints' => []]],
            'six key points' => [['keyPoints' => ['a', 'b', 'c', 'd', 'e', 'f']]],
            'non-string key point' => [['keyPoints' => ['ok', 42]]],
            'four related topics' => [['relatedTopics' => ['a', 'b', 'c', 'd']]],
            'related topics not a list' => [['relatedTopics' => 'pgvector']],
        ];
    }

    #[Test]
    public function it_rejects_a_payload_that_is_not_an_object(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessageMatches('/\(root\): expected an object/');

        $this->validator->validate('not an object');
    }

    /**
     * @param array<string, mixed> $override
     *
     * @return array<string, mixed>
     */
    private function valid(array $override = []): array
    {
        return [
            'topic' => 'Vector Databases',
            'summary' => 'Vector databases store high-dimensional embeddings for semantic search.',
            'keyPoints' => [
                'HNSW indexing enables sub-linear search',
                'pgvector adds vectors to PostgreSQL',
            ],
            'category' => 'technology',
            'confidenceScore' => 0.92,
            ...$override,
        ];
    }
}
