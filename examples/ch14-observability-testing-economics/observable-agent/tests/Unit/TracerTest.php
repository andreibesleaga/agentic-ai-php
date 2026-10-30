<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch14\ObservableAgent\Unit;

use AgenticAi\Ch14\ObservableAgent\FixedClock;
use AgenticAi\Ch14\ObservableAgent\Tracing\ConsoleSpanExporter;
use AgenticAi\Ch14\ObservableAgent\Tracing\SpanStatus;
use AgenticAi\Ch14\ObservableAgent\Tracing\Tracer;
use OpenTelemetry\API\Trace\StatusCode;
use OpenTelemetry\SDK\Trace\EventInterface;
use OpenTelemetry\SDK\Trace\SpanDataInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The wiring between this example and the OpenTelemetry SDK.
 *
 * `Tracer` and `Span` are now thin adapters over the real SDK, so what is worth
 * testing is exactly the two things the adapters add: that the **injected clock**
 * reaches the SDK's timestamps (rather than OTel's global one), and that nesting
 * is established explicitly. Everything else — attribute storage, status
 * semantics, the processor/exporter handshake — is the SDK's own tested
 * behaviour, and this suite asserts on the exported `SpanData` rather than
 * re-testing it.
 */
final class TracerTest extends TestCase
{
    #[Test]
    public function a_span_is_timestamped_from_the_injected_clock_not_from_otels_own(): void
    {
        // The whole determinism argument in one assertion: OTel would stamp this
        // span from its global clock, and `Clock::setDefault()` — the SDK's way
        // to redirect that — is static mutable state this repository forbids.
        // Passing the timestamps explicitly is the supported alternative.
        $tracer = new Tracer(new FixedClock(stepMs: 5.0), new ConsoleSpanExporter(silent: true));

        $tracer->start('work')->end();

        self::assertSame(5.0, $this->durationMs($tracer->span('work')));
    }

    #[Test]
    public function ending_a_span_twice_records_it_once(): void
    {
        // The loop returns early from several places; a double close would pop
        // the nesting stack twice and mis-parent everything after it.
        $tracer = new Tracer(new FixedClock(stepMs: 5.0), new ConsoleSpanExporter(silent: true));
        $span = $tracer->start('once');

        $span->end();
        $span->end();

        self::assertCount(1, $tracer->spans());
        self::assertSame(5.0, $this->durationMs($tracer->span('once')));
    }

    #[Test]
    public function a_span_is_parented_to_whichever_span_was_open_when_it_started(): void
    {
        $tracer = new Tracer(new FixedClock(), new ConsoleSpanExporter(silent: true));

        $outer = $tracer->start('outer');
        $inner = $tracer->start('inner');
        $inner->end();
        // Closing the inner span puts the next span back under `outer`, not at
        // the root — which is what `agent.plan` and `verifier.check` rely on to
        // come out as siblings under `agent.execute`.
        $tracer->start('sibling')->end();
        $outer->end();

        $root = $tracer->span('outer');
        self::assertNotNull($root);
        self::assertSame($root->getSpanId(), $tracer->span('inner')?->getParentSpanId());
        self::assertSame($root->getSpanId(), $tracer->span('sibling')?->getParentSpanId());
        self::assertSame($root->getTraceId(), $tracer->span('inner')?->getTraceId());
        self::assertFalse($root->getParentContext()->isValid());
    }

    #[Test]
    public function a_span_that_never_ended_is_never_exported(): void
    {
        // Replaces an older assertion that an unfinished span reports a zero
        // duration: with a real SDK an unfinished span has no `SpanData` at all,
        // which is a stronger statement of the same idea — nothing reaches a
        // backend until it ends.
        $tracer = new Tracer(new FixedClock(stepMs: 5.0), new ConsoleSpanExporter(silent: true));

        $tracer->start('open');

        self::assertSame([], $tracer->spans());
        self::assertNull($tracer->span('open'));
    }

    #[Test]
    public function an_unknown_span_name_yields_null(): void
    {
        $tracer = new Tracer(new FixedClock(), new ConsoleSpanExporter(silent: true));

        self::assertNull($tracer->span('never.started'));
    }

    #[Test]
    public function attributes_and_events_are_recorded_in_order(): void
    {
        $tracer = new Tracer(new FixedClock(), new ConsoleSpanExporter(silent: true));
        $span = $tracer->start('work');

        $span->setAttribute('a', 1)->setAttribute('b', 'two')->addEvent('first')->addEvent('second');
        $span->end();

        $data = $tracer->span('work');
        self::assertNotNull($data);
        self::assertSame(['a' => 1, 'b' => 'two'], $data->getAttributes()->toArray());
        self::assertSame(['first', 'second'], $this->eventNames($data));
    }

    #[Test]
    public function a_silent_exporter_prints_nothing(): void
    {
        $tracer = new Tracer(new FixedClock(), new ConsoleSpanExporter(silent: true));

        ob_start();
        $tracer->start('quiet')->end();

        self::assertSame('', (string) ob_get_clean());
    }

    #[Test]
    public function a_console_exporter_prints_the_span_when_it_ends(): void
    {
        // A frozen clock, not an advancing one: an event carries a timestamp of
        // its own, so an auto-advancing clock would make the duration a puzzle.
        $tracer = new Tracer(new FixedClock());
        $span = $tracer->start('agent.plan');
        $span->setAttribute('gen_ai.request.model', 'x/y')->addEvent('degraded')->fail('boom');

        ob_start();
        $span->end();
        $printed = (string) ob_get_clean();

        self::assertStringContainsString('agent.plan (0.0ms)', $printed);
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
        self::assertSame(StatusCode::STATUS_OK, $tracer->span('ok.span')?->getStatus()->getCode());
    }

    #[Test]
    public function a_child_span_prints_indented_under_its_parent(): void
    {
        // The one thing a `SpanData` cannot tell the exporter — how deep it sits
        // — so the tracer tells it, and the rendered tree is what proves it.
        $tracer = new Tracer(new FixedClock());

        ob_start();
        $parent = $tracer->start('agent.execute');
        $tracer->start('agent.plan')->end();
        $parent->end();
        $printed = (string) ob_get_clean();

        self::assertSame("  [.] agent.plan (0.0ms)\n[.] agent.execute (0.0ms)\n", $printed);
    }

    #[Test]
    public function the_status_glyphs_are_stable(): void
    {
        self::assertSame('.', SpanStatus::Unset->glyph());
        self::assertSame('+', SpanStatus::Ok->glyph());
        self::assertSame('x', SpanStatus::Error->glyph());

        // The enum is keyed on the SDK's own status codes, because the exporter
        // maps whatever OTel reports straight onto a glyph.
        self::assertSame(StatusCode::STATUS_UNSET, SpanStatus::Unset->value);
        self::assertSame(StatusCode::STATUS_OK, SpanStatus::Ok->value);
        self::assertSame(StatusCode::STATUS_ERROR, SpanStatus::Error->value);
    }

    private function durationMs(?SpanDataInterface $span): float
    {
        self::assertNotNull($span);

        return ($span->getEndEpochNanos() - $span->getStartEpochNanos()) / 1_000_000;
    }

    /** @return list<string> */
    private function eventNames(SpanDataInterface $span): array
    {
        return array_map(static fn (EventInterface $event): string => $event->getName(), $span->getEvents());
    }
}
