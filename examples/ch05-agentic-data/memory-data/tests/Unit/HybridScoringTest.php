<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch05\MemoryData\Unit;

use AgenticAi\Ch05\MemoryData\FixedClock;
use AgenticAi\Ch05\MemoryData\Memory\HybridMemoryVault;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The scoring formula itself (§5.4).
 *
 * These numbers are printed in the book, so they are asserted literally rather
 * than read back from the class: if someone "tunes" alpha, this test fails and
 * the book and the code are known to disagree. Every timestamp comes from a
 * {@see FixedClock}, so the decay assertions are exact, not approximate.
 */
final class HybridScoringTest extends TestCase
{
    private const float T0 = 1_700_000_000_000.0;

    private const float ONE_HOUR_MS = 3_600_000.0;

    #[Test]
    public function it_pins_the_hyperparameters_published_in_the_chapter(): void
    {
        self::assertSame(0.70, HybridMemoryVault::ALPHA, 'alpha: semantic relevance');
        self::assertSame(0.20, HybridMemoryVault::BETA, 'beta: temporal recency');
        self::assertSame(0.10, HybridMemoryVault::GAMMA, 'gamma: explicit importance');
        self::assertSame(0.00005, HybridMemoryVault::DECAY_LAMBDA, 'lambda: exp(-0.00005 * age)');
        self::assertSame(10, HybridMemoryVault::MAX_IMPORTANCE);
    }

    #[Test]
    public function the_weights_sum_to_one(): void
    {
        $total = HybridMemoryVault::ALPHA + HybridMemoryVault::BETA + HybridMemoryVault::GAMMA;

        self::assertEqualsWithDelta(1.0, $total, 1e-12);
    }

    #[Test]
    public function it_decays_recency_exponentially_in_age_seconds(): void
    {
        [$clock, $vault] = $this->vaultAtT0();
        $vault->store('an hour ago', $this->unit(4, 0));
        $clock->advance(self::ONE_HOUR_MS);

        [$retrieved] = $vault->retrieve($this->unit(4, 0), 1);

        // exp(-0.00005 * 3600) — one hour of age, in seconds, not milliseconds.
        self::assertEqualsWithDelta(exp(-0.18), $retrieved->recencyDecay, 1e-12);
    }

    #[Test]
    public function a_brand_new_memory_has_a_recency_decay_of_exactly_one(): void
    {
        [, $vault] = $this->vaultAtT0();
        $vault->store('just now', $this->unit(4, 0));

        [$retrieved] = $vault->retrieve($this->unit(4, 0), 1);

        self::assertSame(1.0, $retrieved->recencyDecay);
    }

    #[Test]
    public function it_computes_the_hybrid_score_by_the_published_formula(): void
    {
        [$clock, $vault] = $this->vaultAtT0();
        $vault->store('exact', $this->unit(4, 0), 5);
        $clock->advance(self::ONE_HOUR_MS);

        [$retrieved] = $vault->retrieve($this->unit(4, 0), 1);

        $expected = 0.70 * 1.0 + 0.20 * exp(-0.18) + 0.10 * 0.5;
        self::assertEqualsWithDelta($expected, $retrieved->hybridScore, 1e-12);
        self::assertEqualsWithDelta(1.0, $retrieved->cosineSimilarity, 1e-12);
    }

    #[Test]
    public function importance_weighting_boosts_score_for_high_importance_entries(): void
    {
        [, $vault] = $this->vaultAtT0();
        $vector = $this->unit(4, 0);
        $vault->store('low importance', $vector, 1);
        $vault->store('high importance', $vector, 10);

        $results = $vault->retrieve($vector, 2);

        self::assertSame('high importance', $results[0]->entry->content);
        $delta = $results[0]->hybridScore - $results[1]->hybridScore;
        self::assertEqualsWithDelta(HybridMemoryVault::GAMMA * 0.9, $delta, 1e-12);
    }

    #[Test]
    public function recency_can_outrank_an_equally_relevant_but_stale_memory(): void
    {
        [$clock, $vault] = $this->vaultAtT0();
        $vault->store('stale', $this->unit(4, 0));
        $clock->advance(self::ONE_HOUR_MS * 24 * 30); // ~30 days
        $vault->store('fresh', $this->unit(4, 0));

        $results = $vault->retrieve($this->unit(4, 0), 2);

        self::assertSame('fresh', $results[0]->entry->content);
        self::assertGreaterThan($results[1]->recencyDecay, $results[0]->recencyDecay);
    }

    #[Test]
    public function hybrid_score_is_bounded_in_a_reasonable_range(): void
    {
        [, $vault] = $this->vaultAtT0();
        $vault->store('test', $this->unit(4, 0), 5);

        [$retrieved] = $vault->retrieve($this->unit(4, 0), 1);

        self::assertGreaterThan(0.0, $retrieved->hybridScore);
        self::assertLessThanOrEqual(1.1, $retrieved->hybridScore);
    }

    #[Test]
    public function cosine_similarity_field_matches_the_direct_computation(): void
    {
        [, $vault] = $this->vaultAtT0();
        $stored = $this->unit(4, 0);
        $vault->store('test', $stored);

        [$retrieved] = $vault->retrieve($stored, 1);

        self::assertEqualsWithDelta(1.0, $retrieved->cosineSimilarity, 1e-12);
    }

    /** @return array{FixedClock, HybridMemoryVault} */
    private function vaultAtT0(): array
    {
        $clock = new FixedClock(self::T0);

        return [$clock, new HybridMemoryVault($clock)];
    }

    /** @return list<float> */
    private function unit(int $dimensions, int $hotIndex): array
    {
        $vector = array_fill(0, $dimensions, 0.0);
        $vector[$hotIndex] = 1.0;

        return $vector;
    }
}
