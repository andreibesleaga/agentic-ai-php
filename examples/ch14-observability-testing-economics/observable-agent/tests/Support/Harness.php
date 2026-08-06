<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch14\ObservableAgent\Support;

use AgenticAi\Ch14\ObservableAgent\FixedClock;
use AgenticAi\Ch14\ObservableAgent\Tracing\ConsoleSpanExporter;
use AgenticAi\Ch14\ObservableAgent\Tracing\Tracer;

/**
 * The two things every agent test needs to control: time, and where spans go.
 *
 * One clock drives both the guardrails and the OpenTelemetry tracer, exactly as
 * production wires it — so a test that advances time also moves span durations,
 * and no assertion in this suite depends on how fast this machine is. `$stepMs`
 * is the auto-advance per read, which is how the wall-clock guardrail test jumps
 * past `MAX_WALL_CLOCK_MS` without waiting a single real millisecond. The SDK
 * takes those readings through `setStartTimestamp()` / `end($nanos)`, so nothing
 * here has to touch OTel's global `Clock::setDefault()`.
 *
 * The exporter is silent: spans are *recorded* rather than printed — the SDK's
 * `InMemoryExporter` behaviour — which is what turns §14.9.1's acceptance
 * criterion (a) into an assertion about exported spans instead of about stdout.
 */
final class Harness
{
    public readonly FixedClock $clock;

    public readonly Tracer $tracer;

    public function __construct(float $startMs = FixedClock::START_MS, float $stepMs = 0.0)
    {
        $this->clock = new FixedClock($startMs, $stepMs);
        $this->tracer = new Tracer($this->clock, new ConsoleSpanExporter(silent: true));
    }
}
