<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch13\PersonalAgent\Unit;

use AgenticAi\Ch13\PersonalAgent\Telemetry;
use AgenticAi\Tests\Ch13\PersonalAgent\Support\FixedClock;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../Support/FixedClock.php';

/** Spans: what gets recorded, in what order, and what happens when the work throws. */
final class TelemetryTest extends TestCase
{
    private FixedClock $clock;

    /** @var resource */
    private $stream;

    protected function setUp(): void
    {
        $this->clock = new FixedClock();
        $stream = fopen('php://memory', 'w+');
        self::assertIsResource($stream);
        $this->stream = $stream;
    }

    #[Test]
    public function it_returns_the_value_the_work_produced(): void
    {
        self::assertSame(42, $this->telemetry()->span('work', [], static fn (): int => 42));
    }

    #[Test]
    public function it_times_the_work_against_the_injected_clock(): void
    {
        $telemetry = $this->telemetry();
        $telemetry->span('slow', [], function (): null {
            $this->clock->advance(250);

            return null;
        });

        self::assertSame(250.0, $telemetry->trace()[0]->ms);
    }

    #[Test]
    public function the_trace_records_spans_in_closing_order(): void
    {
        $telemetry = $this->telemetry();
        $telemetry->span('first', [], static fn (): null => null);
        $telemetry->span('second', [], static fn (): null => null);

        self::assertSame(['first', 'second'], array_map(
            static fn (object $span): string => $span->name,
            $telemetry->trace(),
        ));
    }

    #[Test]
    public function a_failing_span_is_recorded_with_the_error_before_the_exception_continues(): void
    {
        $telemetry = $this->telemetry();

        try {
            $telemetry->span('doomed', ['path' => 'x'], static fn (): never => throw new \RuntimeException('nope'));
            self::fail('the exception should have propagated');
        } catch (\RuntimeException) {
            // Expected — the span is the assertion.
        }

        self::assertSame(['path' => 'x', 'error' => \RuntimeException::class], $telemetry->trace()[0]->attrs);
    }

    #[Test]
    public function every_span_is_emitted_as_one_json_line(): void
    {
        $telemetry = $this->telemetry();
        $telemetry->span('llm.call', ['model' => 'claude-haiku-4-5', 'iteration' => 1], static fn (): null => null);

        rewind($this->stream);
        $line = (string) stream_get_contents($this->stream);
        $decoded = json_decode(trim($line), true, 512, \JSON_THROW_ON_ERROR);

        self::assertIsArray($decoded);
        self::assertSame('llm.call', $decoded['span']);
        self::assertSame(['model' => 'claude-haiku-4-5', 'iteration' => 1], $decoded['attrs']);
        self::assertEqualsWithDelta(0.0, $decoded['ms'], 0.001);
        self::assertStringEndsWith("\n", $line);
    }

    private function telemetry(): Telemetry
    {
        return new Telemetry($this->clock, $this->stream);
    }
}
