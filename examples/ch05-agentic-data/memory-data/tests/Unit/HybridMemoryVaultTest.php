<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch05\MemoryData\Unit;

use AgenticAi\Ch05\MemoryData\FixedClock;
use AgenticAi\Ch05\MemoryData\Memory\HybridMemoryVault;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Storage behaviour of the vault — the TypeScript `describe('HybridMemoryVault')`
 * cases that do not concern the scoring formula itself. The formula lives in
 * {@see HybridScoringTest}.
 */
final class HybridMemoryVaultTest extends TestCase
{
    /** An arbitrary fixed instant in the past; nothing here reads the wall clock. */
    private const float T0 = 1_700_000_000_000.0;

    private FixedClock $clock;

    private HybridMemoryVault $vault;

    protected function setUp(): void
    {
        $this->clock = new FixedClock(self::T0);
        $this->vault = new HybridMemoryVault($this->clock);
    }

    #[Test]
    public function it_starts_empty(): void
    {
        self::assertSame(0, $this->vault->size());
        self::assertSame([], $this->vault->retrieve($this->vector(4, 0.5)));
    }

    #[Test]
    public function it_stores_entries_and_increments_size(): void
    {
        $this->vault->store('memory one', $this->vector(4, 0.5));
        $this->vault->store('memory two', $this->vector(4, 0.5));

        self::assertSame(2, $this->vault->size());
    }

    #[Test]
    public function it_assigns_sequential_ids(): void
    {
        self::assertSame('mem_1', $this->vault->store('one', $this->vector(4, 1.0)));
        self::assertSame('mem_2', $this->vault->store('two', $this->vector(4, 1.0)));
        self::assertSame('mem_3', $this->vault->store('three', $this->vector(4, 1.0)));
    }

    #[Test]
    public function it_stamps_each_entry_with_the_injected_clock(): void
    {
        $this->vault->store('written at t0', $this->unit(4, 0));
        $this->clock->advance(5_000.0);

        [$retrieved] = $this->vault->retrieve($this->unit(4, 0), 1);

        self::assertSame(self::T0, $retrieved->entry->stamp->createdAtMs);
    }

    #[Test]
    public function it_defaults_importance_to_one(): void
    {
        $this->vault->store('unweighted', $this->unit(4, 0));

        [$retrieved] = $this->vault->retrieve($this->unit(4, 0), 1);

        self::assertSame(1, $retrieved->entry->stamp->importance);
    }

    #[Test]
    public function it_returns_entries_sorted_by_hybrid_score_descending(): void
    {
        $this->vault->store('relevant', $this->unit(4, 0));
        $this->vault->store('irrelevant', $this->unit(4, 1));

        $results = $this->vault->retrieve($this->unit(4, 0), 2);

        self::assertSame('relevant', $results[0]->entry->content);
        self::assertSame('irrelevant', $results[1]->entry->content);
        self::assertGreaterThan($results[1]->hybridScore, $results[0]->hybridScore);
    }

    #[Test]
    public function it_respects_the_limit_parameter(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->vault->store("memory {$i}", $this->vector(4, $i * 0.1));
        }

        self::assertCount(3, $this->vault->retrieve($this->vector(4, 0.5), 3));
    }

    #[Test]
    public function it_defaults_the_limit_to_five(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->vault->store("memory {$i}", $this->unit(4, $i % 4));
        }

        self::assertCount(5, $this->vault->retrieve($this->unit(4, 0)));
    }

    #[Test]
    public function purge_clears_all_memories_and_resets_the_id_counter(): void
    {
        $this->vault->store('one', $this->vector(4, 1.0));
        $this->vault->store('two', $this->vector(4, 2.0));

        $this->vault->purge();

        self::assertSame(0, $this->vault->size());
        self::assertSame([], $this->vault->retrieve($this->vector(4, 1.0)));
        self::assertSame('mem_1', $this->vault->store('fresh', $this->vector(4, 1.0)));
    }

    /** @return list<float> */
    private function vector(int $dimensions, float $value): array
    {
        return array_fill(0, $dimensions, $value);
    }

    /** @return list<float> */
    private function unit(int $dimensions, int $hotIndex): array
    {
        $vector = array_fill(0, $dimensions, 0.0);
        $vector[$hotIndex] = 1.0;

        return $vector;
    }
}
