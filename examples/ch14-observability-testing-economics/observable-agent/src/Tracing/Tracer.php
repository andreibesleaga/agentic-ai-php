<?php

declare(strict_types=1);

namespace AgenticAi\Ch14\ObservableAgent\Tracing;

use AgenticAi\Ch14\ObservableAgent\Clock;
use OpenTelemetry\API\Trace\TracerInterface;
use OpenTelemetry\Context\Context;
use OpenTelemetry\Context\ContextInterface;
use OpenTelemetry\SDK\Common\Attribute\Attributes;
use OpenTelemetry\SDK\Resource\ResourceInfo;
use OpenTelemetry\SDK\Trace\SpanDataInterface;
use OpenTelemetry\SDK\Trace\SpanProcessor\SimpleSpanProcessor;
use OpenTelemetry\SDK\Trace\TracerProvider;

/**
 * The tracing composition root: a real OpenTelemetry pipeline, assembled here.
 *
 * `TracerProvider` → `SimpleSpanProcessor` → {@see ConsoleSpanExporter}. These
 * are genuine OTel spans — same SDK the Python port uses, same span model, same
 * export path — so the only thing this file adds is *wiring*, plus the two
 * things a book example needs that the SDK's defaults do not give it.
 *
 * **1. The clock is injected, and the SDK is told the time.** This
 * repository's determinism rule says time arrives through a {@see Clock}; OTel PHP's own way
 * to redirect its clock is `OpenTelemetry\API\Common\Time\Clock::setDefault()`,
 * which is global mutable state and is exactly what this repository forbids. It is
 * not needed: every timestamp the SDK takes can be supplied explicitly —
 * `SpanBuilderInterface::setStartTimestamp()`, `SpanInterface::addEvent(…,
 * $timestamp)` and `SpanInterface::end($endEpochNanos)`. This class passes all
 * three from the injected clock, so a `FixedClock` produces spans whose
 * durations are exact to the millisecond and `Clock::setDefault()` is never
 * called anywhere in this example, library or test.
 *
 * **2. Nesting is explicit, not ambient.** The idiomatic way to parent a span
 * is to activate its scope and let the next `spanBuilder()` pick the parent up
 * from the current `Context`. That works, but it is process-wide implicit state:
 * one forgotten `detach()` and an unrelated span becomes a child. Here the
 * parent context is kept in a stack on this object and passed to `setParent()`
 * explicitly, which also gives the exporter the nesting depth it needs to indent
 * (a `SpanData` carries a parent *id*, but not a level).
 *
 * Spans export when they *end*, so children appear before their parents — that
 * is `SimpleSpanProcessor`, not batching. The TypeScript original passes
 * `disableBatch: true` for the same reason: a teaching demo should flush its
 * spans while you are still looking at the terminal.
 *
 * **Privacy default (§14.2.3):** nothing here can capture message content.
 * Callers set metadata attributes — model id, token counts, goal *length* — and
 * no code path in this example puts a prompt or a reply on a span.
 */
final class Tracer
{
    /** `service.name` on the exported resource — what a collector groups by. */
    private const string SERVICE_NAME = 'ch14-observable-agent';

    /** The instrumentation scope: who emitted these spans. */
    private const string SCOPE = 'agentic-ai-php/ch14-observable-agent';

    private const float NANOS_PER_MS = 1_000_000.0;

    private readonly TracerProvider $provider;

    private readonly TracerInterface $otel;

    /** @var list<ContextInterface> one entry per open span, innermost last */
    private array $open = [];

    public function __construct(
        private readonly Clock $clock,
        private readonly ConsoleSpanExporter $exporter = new ConsoleSpanExporter(),
    ) {
        $this->provider = new TracerProvider(
            spanProcessors: new SimpleSpanProcessor($this->exporter),
            // An explicit resource rather than `ResourceInfoFactory::defaultResource()`:
            // the default one sniffs the environment, and a demo that prints a
            // different trace on someone else's laptop is not a demo.
            resource: ResourceInfo::create(Attributes::create(['service.name' => self::SERVICE_NAME])),
        );
        $this->otel = $this->provider->getTracer(self::SCOPE);
    }

    /** @param non-empty-string $name */
    public function start(string $name): Span
    {
        $parent = $this->open === [] ? Context::getRoot() : $this->open[array_key_last($this->open)];
        $otelSpan = $this->otel->spanBuilder($name)
            ->setParent($parent)
            ->setStartTimestamp($this->nowNanos())
            ->startSpan();

        $this->exporter->nestAt($otelSpan->getContext()->getSpanId(), count($this->open));
        $this->open[] = $parent->withContextValue($otelSpan);

        return new Span($otelSpan, $this);
    }

    /**
     * Called by {@see Span::end()}: pops the nesting stack and returns the end
     * timestamp, so the SDK stamps the span from the injected clock.
     */
    public function finish(): int
    {
        array_pop($this->open);

        return $this->nowNanos();
    }

    /**
     * The injected clock in the unit the OTel API speaks.
     *
     * Never zero: `SpanBuilder::setStartTimestamp(0)` is indistinguishable from
     * "no timestamp given", and the SDK then falls back to its own global clock
     * — which would silently undo every guarantee in this class's docblock. One
     * nanosecond of untruth is the cheapest possible fix.
     */
    public function nowNanos(): int
    {
        return max(1, (int) round($this->clock->nowMs() * self::NANOS_PER_MS));
    }

    /**
     * Every span that has been exported, in completion order.
     *
     * This is what makes §14.9.1's acceptance criterion (a) testable at all:
     * "every step emits a span" is an assertion about exported spans, not about
     * stdout. The exporter is doing what the SDK's own `InMemoryExporter` does;
     * it is one class rather than two because the console format is this
     * chapter's teaching artifact and the count is printed by the CLI.
     *
     * @return list<SpanDataInterface>
     */
    public function spans(): array
    {
        return $this->exporter->spans();
    }

    public function span(string $name): ?SpanDataInterface
    {
        return $this->exporter->span($name);
    }

    /** Flush and close the pipeline — a no-op for the console, load-bearing for OTLP. */
    public function shutdown(): void
    {
        $this->provider->shutdown();
    }
}
