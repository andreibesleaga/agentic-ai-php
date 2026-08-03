<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch14\ObservableAgent\Unit;

use AgenticAi\Ch14\ObservableAgent\FixedClock;
use AgenticAi\Ch14\ObservableAgent\Tracing\SpanStatus;
use AgenticAi\Ch14\ObservableAgent\Tracing\Tracer;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The hand-rolled tracer's own mechanics — the sixty lines that stand in for
 * the OpenTelemetry SDK. Since the whole chapter's claim rests on this file
 * being trustworthy, it gets its own tests rather than being covered only
 * incidentally through the agent.
 */
final class TracerTest extends TestCase
{
    #[Test]
    public function a_span_measures_its_duration_from_the_injected_clock(): void
    {
        $tracer = new Tracer(new FixedClock(0.0, 5.0), silent: true);

        $span = $tracer->start('work');
        $span->end();

        self::assertSame(5.0, $span->durationMs());
    }

    #[Test]
    public function ending_a_span_twice_records_it_once(): void
    {
        // The loop returns early from several places; a double close would
        // corrupt the depth counter and mis-nest everything after it.
        $tracer = new Tracer(new FixedClock(0.0, 5.0), silent: true);
        $span = $tracer->start('once');

        $span->end();
        $span->end();

        self::assertCount(1, $tracer->spans());
        self::assertSame(5.0, $span->durationMs());
    }

    #[Test]
    public function nested_spans_report_increasing_depth(): void
    {
        $tracer = new Tracer(new FixedClock(), silent: true);

        $outer = $tracer->start('outer');
        $inner = $tracer->start('inner');

        self::assertSame(0, $outer->depth);
        self::assertSame(1, $inner->depth);

        // Closing the inner span puts the next sibling back at the inner depth,
        // not at the root — which is exactly what `agent.plan` and
        // `verifier.check` rely on to render as siblings under `agent.execute`.
        $inner->end();
        self::assertSame(1, $tracer->start('sibling')->depth);
    }

    #[Test]
    public function a_span_that_never_ended_reports_zero_duration_and_no_status(): void
    {
        $span = (new Tracer(new FixedClock(0.0, 5.0), silent: true))->start('open');

        self::assertSame(0.0, $span->durationMs());
        self::assertSame(SpanStatus::Unset, $span->status());
        self::assertSame('', $span->statusMessage());
    }

    #[Test]
    public function an_unknown_span_name_yields_null(): void
    {
        self::assertNull((new Tracer(new FixedClock(), silent: true))->span('never.started'));
    }

    #[Test]
    public function attributes_and_events_are_recorded_in_order(): void
    {
        $tracer = new Tracer(new FixedClock(), silent: true);
        $span = $tracer->start('work');

        $span->setAttribute('a', 1)->setAttribute('b', 'two')->addEvent('first')->addEvent('second');
        $span->end();

        self::assertSame(['a' => 1, 'b' => 'two'], $span->attributes());
        self::assertSame(['first', 'second'], array_map(
            static fn (object $event): string => $event->name,
            $span->events(),
        ));
        self::assertTrue($span->hasEvent('second'));
        self::assertFalse($span->hasEvent('third'));
    }

    #[Test]
    public function a_silent_tracer_prints_nothing(): void
    {
        $tracer = new Tracer(new FixedClock(), silent: true);

        ob_start();
        $tracer->start('quiet')->end();

        self::assertSame('', (string) ob_get_clean());
    }

    #[Test]
    public function a_non_silent_tracer_prints_the_span_when_it_ends(): void
    {
        $tracer = new Tracer(new FixedClock(0.0, 5.0));
        $span = $tracer->start('agent.plan');
        $span->setAttribute('gen_ai.request.model', 'x/y')->addEvent('degraded')->fail('boom');

        ob_start();
        $span->end();
        $printed = (string) ob_get_clean();

        self::assertStringContainsString('agent.plan', $printed);
        self::assertStringContainsString('gen_ai.request.model=x/y', $printed);
        self::assertStringContainsString('event=degraded', $printed);
        self::assertStringContainsString('status=boom', $printed);
        self::assertStringContainsString('[x]', $printed);
    }

    #[Test]
    public function a_successful_span_prints_the_ok_glyph_and_boolean_attributes(): void
    {
        $tracer = new Tracer(new FixedClock());
        $span = $tracer->start('ok.span')->setAttribute('cached', true)->succeed();

        ob_start();
        $span->end();
        $printed = (string) ob_get_clean();

        self::assertStringContainsString('[+]', $printed);
        self::assertStringContainsString('cached=true', $printed);
        self::assertSame(SpanStatus::Ok, $span->status());
    }

    #[Test]
    public function the_status_glyphs_are_stable(): void
    {
        self::assertSame('.', SpanStatus::Unset->glyph());
        self::assertSame('+', SpanStatus::Ok->glyph());
        self::assertSame('x', SpanStatus::Error->glyph());
    }
}
