<?php

declare(strict_types=1);

namespace AgenticAi\Ch13\PersonalAgent;

/**
 * Minimal OTel-shaped span emitter: one JSON line per span, on STDERR.
 *
 * STDERR is not a style choice. STDOUT already carries two things that cannot
 * tolerate a stray byte — the CLI channel's reply text, and (in the child
 * process this example spawns) newline-framed JSON-RPC. Chapter 14 swaps this
 * class for a real OpenTelemetry SDK and the `span(name, attrs, fn)` call sites
 * in {@see Orchestrator} do not change; that is the whole reason the shape is
 * this dull.
 *
 * One instance covers one run: it accumulates that run's trace, which is then
 * handed back on the {@see AgentResult}.
 */
final class Telemetry
{
    /** @var list<Span> */
    private array $spans = [];

    /** @var resource */
    private $output;

    /** @param resource $output where the JSON lines go — STDERR in production */
    public function __construct(
        private readonly MillisecondClock $clock,
        $output,
    ) {
        $this->output = $output;
    }

    /**
     * Time `$fn`, record a span, return its value.
     *
     * A throwing `$fn` still produces a span — tagged with `error` — before the
     * exception continues on its way. An operation that failed is exactly the
     * one you want in the trace.
     *
     * @template T
     *
     * @param array<string, scalar|null> $attrs
     * @param \Closure(): T              $fn
     *
     * @return T
     */
    public function span(string $name, array $attrs, \Closure $fn): mixed
    {
        $start = $this->clock->nowMs();

        try {
            $result = $fn();
        } catch (\Throwable $error) {
            // Not a swallow: the span is recorded and the exception re-thrown
            // one line later, so the caller's own error handling is untouched.
            // Only the class name is recorded: the message can carry provider text.
            $this->record(new Span($name, [...$attrs, 'error' => $error::class], $this->elapsed($start)));

            throw $error;
        }

        $this->record(new Span($name, $attrs, $this->elapsed($start)));

        return $result;
    }

    /**
     * The spans recorded so far, in closing order.
     *
     * @return list<Span>
     */
    public function trace(): array
    {
        return $this->spans;
    }

    private function elapsed(float $start): float
    {
        return $this->clock->nowMs() - $start;
    }

    private function record(Span $span): void
    {
        $this->spans[] = $span;
        fwrite($this->output, $span->toJson() . "\n");
    }
}
