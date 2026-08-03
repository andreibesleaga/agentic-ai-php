<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch04\ResearchLoop\Unit;

use AgenticAi\Ch04\ResearchLoop\ConsoleTrace;
use AgenticAi\Ch04\ResearchLoop\FixedClock;
use AgenticAi\Ch04\ResearchLoop\RecordedTrace;
use PHPUnit\Framework\TestCase;

/** The trace seam: a frozen clock makes the printed format byte-stable. */
final class TraceTest extends TestCase
{
    public function testConsoleTracePrintsTheTypeScriptLineFormat(): void
    {
        $trace = new ConsoleTrace(new FixedClock());

        ob_start();
        $trace->log('THOUGHT', 'tool: web_search');
        $printed = (string) ob_get_clean();

        self::assertSame("[09:41:07] THOUGHT      tool: web_search\n", $printed);
    }

    public function testConsoleTracePadsShortTagsToTwelveColumns(): void
    {
        $trace = new ConsoleTrace(new FixedClock(new \DateTimeImmutable('2026-01-15T00:00:00+00:00')));

        ob_start();
        $trace->log('USER', 'hi');
        $printed = (string) ob_get_clean();

        self::assertSame('[00:00:00] USER         hi' . "\n", $printed);
    }

    public function testRecordedTraceKeepsEveryLineInOrder(): void
    {
        $trace = new RecordedTrace();
        $trace->log('USER', 'goal');
        $trace->log('ANSWER', 'done');

        self::assertSame(['USER', 'ANSWER'], $trace->tags());
        self::assertSame([
            ['tag' => 'USER', 'body' => 'goal'],
            ['tag' => 'ANSWER', 'body' => 'done'],
        ], $trace->lines());
    }

    public function testRecordedTraceReportsMissingTags(): void
    {
        $trace = new RecordedTrace();
        $trace->log('USER', 'goal');

        self::assertTrue($trace->hasTag('USER'));
        self::assertFalse($trace->hasTag('CEILING'));
    }
}
