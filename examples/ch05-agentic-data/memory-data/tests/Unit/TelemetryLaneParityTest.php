<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch05\MemoryData\Unit;

use AgenticAi\Ch05\MemoryData\Validation\FastTelemetryValidator;
use AgenticAi\Ch05\MemoryData\Validation\SchemaTelemetryValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The test that makes the dual-validator boundary honest.
 *
 * The TypeScript original runs two validation libraries because the LLM edge
 * and the telemetry firehose have genuinely different economics. This port
 * keeps that duality — a declarative lane and a hand-written one — and the
 * only reason it is safe to run the cheap lane in production is right here:
 * for every payload below, both lanes must return the *same* verdict and the
 * *same* error list. If one of them drifts, this fails, and one of them is
 * wrong.
 */
final class TelemetryLaneParityTest extends TestCase
{
    private FastTelemetryValidator $fast;

    private SchemaTelemetryValidator $declarative;

    protected function setUp(): void
    {
        $this->fast = new FastTelemetryValidator();
        $this->declarative = new SchemaTelemetryValidator();
    }

    #[Test]
    #[DataProvider('payloads')]
    public function both_lanes_agree_on_every_payload(mixed $payload): void
    {
        self::assertSame(
            $this->declarative->check($payload),
            $this->fast->check($payload),
            'the declarative and hand-written telemetry lanes disagree',
        );
    }

    #[Test]
    public function the_lanes_agree_that_the_canonical_event_is_valid(): void
    {
        self::assertSame([], $this->fast->check(self::valid()));
        self::assertSame([], $this->declarative->check(self::valid()));
    }

    #[Test]
    public function both_lanes_report_every_violation_not_just_the_first(): void
    {
        $broken = self::valid(['eventId' => 'nope', 'timestamp' => 'soon']);

        self::assertCount(2, $this->fast->check($broken));
        self::assertSame($this->declarative->check($broken), $this->fast->check($broken));
    }

    /** @return array<string, array{mixed}> */
    public static function payloads(): array
    {
        $cases = [
            'valid' => self::valid(),
            'bad uuid' => self::valid(['eventId' => 'not-a-uuid']),
            'uuid with wrong groups' => self::valid(['eventId' => '123e4567-e89b-12d3-a456-4266141740']),
            'numeric event id' => self::valid(['eventId' => 42]),
            'missing event id' => self::without('eventId'),
            'numeric agent id' => self::valid(['agentId' => 7]),
            'null workflow id' => self::valid(['workflowId' => null]),
            'string timestamp' => self::valid(['timestamp' => '1700000000000']),
            'bool timestamp' => self::valid(['timestamp' => true]),
            'int timestamp' => self::valid(['timestamp' => 1_700_000_000]),
            'unknown event type' => self::valid(['eventType' => 'UNKNOWN_EVENT']),
            'lowercase event type' => self::valid(['eventType' => 'task_completed']),
            'null event type' => self::valid(['eventType' => null]),
            'missing metrics' => self::without('metrics'),
            'metrics not an object' => self::valid(['metrics' => 'none']),
            'bool metric' => self::withMetric('tokensGenerated', true),
            'string metric' => self::withMetric('latencyMs', '1200'),
            'null metric' => self::withMetric('cpuUsagePercent', null),
            'int metric' => self::withMetric('memoryConsumedKb', 256),
            'everything wrong' => ['nope'],
            'null payload' => [null],
            'list payload' => [[1, 2, 3]],
        ];

        return array_map(static fn (mixed $payload): array => [$payload], $cases);
    }

    /**
     * @param array<string, mixed> $override
     *
     * @return array<string, mixed>
     */
    private static function valid(array $override = []): array
    {
        return [
            'eventId' => '123e4567-e89b-12d3-a456-426614174000',
            'agentId' => 'agent-01',
            'workflowId' => 'wf-001',
            'timestamp' => 1_700_000_000_000.0,
            'eventType' => 'TASK_COMPLETED',
            'metrics' => [
                'cpuUsagePercent' => 12.5,
                'memoryConsumedKb' => 256.0,
                'tokensGenerated' => 480.0,
                'latencyMs' => 1200.0,
            ],
            ...$override,
        ];
    }

    /** @return array<string, mixed> */
    private static function without(string $field): array
    {
        $payload = self::valid();
        unset($payload[$field]);

        return $payload;
    }

    /** @return array<string, mixed> */
    private static function withMetric(string $field, mixed $value): array
    {
        $payload = self::valid();
        $metrics = $payload['metrics'];
        $metrics[$field] = $value;
        $payload['metrics'] = $metrics;

        return $payload;
    }
}
