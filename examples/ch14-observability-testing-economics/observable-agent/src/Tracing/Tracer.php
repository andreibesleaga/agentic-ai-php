<?php

declare(strict_types=1);

namespace AgenticAi\Ch14\ObservableAgent\Tracing;

use AgenticAi\Ch14\ObservableAgent\Clock;

/**
 * A minimal console tracer — the substitute for OpenTelemetry in this port.
 *
 * **Why hand-rolled.** The TypeScript original wires `@opentelemetry/sdk-*`
 * plus Traceloop, which auto-instruments the provider SDKs on construction.
 * PHP has no comparable OTel story: `open-telemetry/opentelemetry-php` exists
 * but wants a PECL extension and a contrib package per instrumentation, which
 * is a large amount of setup to explain for three spans. So this file — about
 * sixty lines — does what the chapter actually needs, and the *shape* is the
 * real OTel one, so swapping in the real SDK later is a mechanical change.
 * For production observability from PHP, see the README: Langfuse and
 * LangSmith are both reachable over plain REST.
 *
 * Spans print when they *end*, so children appear before their parents,
 * exactly as OTel's `ConsoleSpanExporter` behaves with a simple (unbatched)
 * processor. The TypeScript original passes `disableBatch: true` for the same
 * reason: a teaching demo should flush its spans while you are still looking
 * at the terminal.
 *
 * **Privacy default (§14.2.3):** nothing here can capture message content.
 * Callers set metadata attributes — model id, token counts, goal *length* —
 * and this class has no code path that would print a prompt or a reply.
 */
final class Tracer
{
    /** @var list<Span> */
    private array $finished = [];

    private int $depth = 0;

    /**
     * @param bool $silent record without printing — every test uses this, so
     *                     the suite asserts on spans instead of on stdout
     */
    public function __construct(
        private readonly Clock $clock,
        private readonly bool $silent = false,
    ) {
    }

    public function start(string $name): Span
    {
        $span = new Span($name, $this->depth, $this->clock->nowMs(), $this);
        $this->depth++;

        return $span;
    }

    /** Called by {@see Span::end()}. Returns the end timestamp. */
    public function finish(Span $span): float
    {
        $this->depth = max(0, $this->depth - 1);
        $this->finished[] = $span;
        $endedMs = $this->clock->nowMs();

        if (!$this->silent) {
            echo $this->render($span, $endedMs) . "\n";
        }

        return $endedMs;
    }

    /**
     * Every span that has ended, in completion order.
     *
     * This is what makes §14.9.1's acceptance criterion (a) testable at all:
     * "every step emits a span" is an assertion about state, not about stdout.
     *
     * @return list<Span>
     */
    public function spans(): array
    {
        return $this->finished;
    }

    public function span(string $name): ?Span
    {
        foreach ($this->finished as $span) {
            if ($span->name === $name) {
                return $span;
            }
        }

        return null;
    }

    private function render(Span $span, float $endedMs): string
    {
        $line = sprintf(
            '%s[%s] %s (%.1fms)',
            str_repeat('  ', $span->depth),
            $span->status()->glyph(),
            $span->name,
            $endedMs - $span->startedMs,
        );

        $detail = $this->pairs($span->attributes());
        foreach ($span->events() as $event) {
            $detail[] = 'event=' . $event->name;
        }
        if ($span->statusMessage() !== '') {
            $detail[] = 'status=' . $span->statusMessage();
        }

        return $detail === [] ? $line : $line . ' ' . implode(' ', $detail);
    }

    /**
     * @param array<string, string|int|float|bool> $attributes
     *
     * @return list<string>
     */
    private function pairs(array $attributes): array
    {
        $pairs = [];
        foreach ($attributes as $key => $value) {
            $pairs[] = $key . '=' . (is_bool($value) ? var_export($value, true) : (string) $value);
        }

        return $pairs;
    }
}
