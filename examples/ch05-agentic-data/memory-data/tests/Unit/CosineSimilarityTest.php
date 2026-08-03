<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch05\MemoryData\Unit;

use AgenticAi\Ch05\MemoryData\Memory\CosineSimilarity;
use AgenticAi\Ch05\MemoryData\Memory\DimensionMismatchException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Case-for-case port of the TypeScript `describe('cosineSimilarity')` block,
 * plus the branch the TypeScript suite reaches only indirectly.
 */
final class CosineSimilarityTest extends TestCase
{
    private CosineSimilarity $cosine;

    protected function setUp(): void
    {
        $this->cosine = new CosineSimilarity();
    }

    #[Test]
    public function it_returns_one_for_identical_vectors(): void
    {
        $vector = [1.0, 2.0, 3.0, 4.0];

        self::assertEqualsWithDelta(1.0, $this->cosine->between($vector, $vector), 1e-9);
    }

    #[Test]
    public function it_returns_zero_for_orthogonal_vectors(): void
    {
        $a = [1.0, 0.0, 0.0, 0.0];
        $b = [0.0, 1.0, 0.0, 0.0];

        self::assertEqualsWithDelta(0.0, $this->cosine->between($a, $b), 1e-9);
    }

    #[Test]
    public function it_returns_minus_one_for_opposite_unit_vectors(): void
    {
        self::assertEqualsWithDelta(-1.0, $this->cosine->between([1.0, 0.0], [-1.0, 0.0]), 1e-9);
    }

    #[Test]
    public function it_returns_zero_for_a_zero_vector(): void
    {
        // A zero vector has no direction; the guard keeps the score finite
        // instead of producing NaN through a division by zero.
        self::assertSame(0.0, $this->cosine->between([0.0, 0.0, 0.0], [1.0, 2.0, 3.0]));
    }

    #[Test]
    public function it_returns_zero_when_both_vectors_are_zero(): void
    {
        self::assertSame(0.0, $this->cosine->between([0.0, 0.0], [0.0, 0.0]));
    }

    #[Test]
    public function it_throws_for_mismatched_dimensions(): void
    {
        $this->expectException(DimensionMismatchException::class);
        $this->expectExceptionMessage('Vector dimension mismatch');

        $this->cosine->between([1.0, 2.0], [1.0, 2.0, 3.0]);
    }

    #[Test]
    public function it_scores_partially_aligned_vectors_between_zero_and_one(): void
    {
        // 45 degrees apart -> cos(45 deg) = sqrt(2)/2.
        $score = $this->cosine->between([1.0, 0.0], [1.0, 1.0]);

        self::assertEqualsWithDelta(sqrt(2) / 2, $score, 1e-9);
    }
}
