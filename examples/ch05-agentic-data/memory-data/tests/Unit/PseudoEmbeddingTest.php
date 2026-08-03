<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch05\MemoryData\Unit;

use AgenticAi\Ch05\MemoryData\Llm\PseudoEmbedding;
use AgenticAi\Ch05\MemoryData\Memory\CosineSimilarity;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The offline embedding is what lets the vault tests and the offline demo
 * assert on *real* similarity numbers with no network call, so its three
 * load-bearing properties are pinned here: purity, unit length, and the fact
 * that shared vocabulary actually scores higher.
 */
final class PseudoEmbeddingTest extends TestCase
{
    private PseudoEmbedding $embedding;

    private CosineSimilarity $cosine;

    protected function setUp(): void
    {
        $this->embedding = new PseudoEmbedding();
        $this->cosine = new CosineSimilarity();
    }

    #[Test]
    public function it_is_a_pure_function_of_its_input(): void
    {
        $first = $this->embedding->vectorFor('hybrid memory scoring');
        $second = $this->embedding->vectorFor('hybrid memory scoring');

        self::assertSame($first, $second);
    }

    #[Test]
    public function it_matches_the_dimensionality_of_the_model_it_stands_in_for(): void
    {
        // text-embedding-3-small returns 1536 dimensions; nothing downstream
        // should be able to tell which lane produced a vector.
        self::assertCount(PseudoEmbedding::DIMENSIONS, $this->embedding->vectorFor('anything'));
        self::assertSame(1536, PseudoEmbedding::DIMENSIONS);
    }

    #[Test]
    public function it_returns_a_unit_vector(): void
    {
        $vector = $this->embedding->vectorFor('vector databases and semantic search', 64);

        self::assertEqualsWithDelta(1.0, $this->cosine->between($vector, $vector), 1e-12);
    }

    #[Test]
    public function empty_text_produces_the_zero_vector(): void
    {
        $vector = $this->embedding->vectorFor('   ...   ', 16);

        self::assertSame(array_fill(0, 16, 0.0), $vector);
    }

    #[Test]
    public function shared_vocabulary_scores_higher_than_unrelated_text(): void
    {
        $query = $this->embedding->vectorFor('hybrid memory scoring with recency decay');
        $related = $this->embedding->vectorFor('hybrid scoring blends similarity with recency decay');
        $unrelated = $this->embedding->vectorFor('braised fennel with orange and olive oil');

        self::assertGreaterThan(
            $this->cosine->between($query, $unrelated),
            $this->cosine->between($query, $related),
        );
    }

    #[Test]
    public function it_hashes_words_and_character_trigrams(): void
    {
        $features = $this->embedding->features('ab cd');

        self::assertContains('w:ab', $features);
        self::assertContains('w:cd', $features);
        self::assertContains('3:ab ', $features);
        self::assertContains('3:b c', $features);
        self::assertContains('3: cd', $features);
    }

    #[Test]
    public function it_is_case_and_punctuation_insensitive(): void
    {
        self::assertSame(
            $this->embedding->vectorFor('Vector Databases!', 32),
            $this->embedding->vectorFor('vector, databases', 32),
        );
    }
}
