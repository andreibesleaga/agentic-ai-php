<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch10\ArchetypeArena;

use AgenticAi\Ch10\ArchetypeArena\Compare;
use AgenticAi\Ch10\ArchetypeArena\FixedClock;
use AgenticAi\Ch10\ArchetypeArena\Tickets;
use PHPUnit\Framework\TestCase;

/**
 * Mock-driven end-to-end: all four archetypes run over the same batch, the
 * table has 4 rows, every ticket is resolved, and consensus records >= 3x
 * hierarchical's per-ticket resolution calls (mirrors TS `compare.test.ts`).
 */
final class CompareTest extends TestCase
{
    public function testAllFourArchetypesResolveEveryTicket(): void
    {
        $results = Compare::runAll(Tickets::all(), new FixedClock([0.0, 1.0]));

        self::assertCount(4, $results);
        foreach ($results as $r) {
            self::assertCount(4, $r->resolutions, "{$r->name} should resolve all 4 tickets");
            self::assertSame([], $r->unclaimed);
        }
    }

    public function testRenderTableHasFourDataRows(): void
    {
        $results = Compare::runAll(Tickets::all(), new FixedClock([0.0, 1.0]));
        $table = Compare::renderTable($results);
        $lines = explode("\n", trim($table));

        self::assertCount(6, $lines); // header + separator rule + 4 archetype rows
        self::assertStringContainsString('Archetype', $lines[0]);
    }

    public function testConsensusRecordsAtLeastThreeTimesHierarchicalsResolveCalls(): void
    {
        $results = Compare::runAll(Tickets::all(), new FixedClock([0.0, 1.0]));
        $byName = [];
        foreach ($results as $r) {
            $byName[$r->name] = $r;
        }

        $hierarchicalResolveCalls = $byName['hierarchical']->metrics->resolveCalls; // 1 per ticket = 4
        $consensusResolveCalls = $byName['consensus']->metrics->resolveCalls; // 3 per ticket = 12

        self::assertGreaterThanOrEqual($hierarchicalResolveCalls * 3, $consensusResolveCalls);
    }
}
