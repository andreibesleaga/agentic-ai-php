<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch10\ArchetypeArena;

use AgenticAi\Ch10\ArchetypeArena\FixedClock;
use AgenticAi\Ch10\ArchetypeArena\MetricsCollector;
use AgenticAi\Ch10\ArchetypeArena\Usage;
use PHPUnit\Framework\TestCase;

/**
 * Accounting math for `MetricsCollector`, driven entirely by a `FixedClock`
 * so wall-ms is a deterministic delta — zero flakiness (ch10 §10.5 metrics).
 */
final class MetricsTest extends TestCase
{
    public function testAccountingMathWithFixedClock(): void
    {
        $clock = new FixedClock([100.0, 250.0]);
        $metrics = new MetricsCollector('test-archetype', $clock);

        $metrics->start();
        $metrics->record(new Usage(10, 20), 'coord', 1);
        $metrics->record(new Usage(30, 5), 'resolve', 2);
        $metrics->resolveTicket('T1');
        $metrics->resolveTicket('T1'); // idempotent
        $metrics->resolveTicket('T2');
        $metrics->finish();

        $snapshot = $metrics->snapshot();

        self::assertSame('test-archetype', $snapshot->archetype);
        self::assertSame(150.0, $snapshot->wallMs);
        self::assertSame(3, $snapshot->llmCalls);
        self::assertSame(1, $snapshot->coordCalls);
        self::assertSame(2, $snapshot->resolveCalls);
        self::assertSame(40, $snapshot->promptTokens);
        self::assertSame(25, $snapshot->completionTokens);
        self::assertSame(65, $snapshot->totalTokens);
        self::assertSame(2, $snapshot->ticketsResolved);
    }

    public function testResolveTicketIsIdempotentViaCollectorApi(): void
    {
        $metrics = new MetricsCollector('x', new FixedClock([0.0]));
        $metrics->resolveTicket('T1');
        $metrics->resolveTicket('T1');
        $metrics->resolveTicket('T1');

        self::assertSame(1, $metrics->ticketsResolved());
    }

    public function testFixedClockRepeatsFinalValueWhenExhausted(): void
    {
        $clock = new FixedClock([5.0]);

        self::assertSame(5.0, $clock->now());
        self::assertSame(5.0, $clock->now());
        self::assertSame(5.0, $clock->now());
    }

    public function testFixedClockRejectsEmptySchedule(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new FixedClock([]);
    }
}
