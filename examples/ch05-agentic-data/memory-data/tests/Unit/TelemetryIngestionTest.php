<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch05\MemoryData\Unit;

use AgenticAi\Ch05\MemoryData\Validation\EventType;
use AgenticAi\Ch05\MemoryData\Validation\FastTelemetryValidator;
use AgenticAi\Ch05\MemoryData\Validation\TelemetryIngestor;
use AgenticAi\Ch05\MemoryData\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Case-for-case port of the TypeScript
 * `describe('AgentTelemetryEventSchema (Valibot)')` block, against the lane the
 * hot path runs.
 */
final class TelemetryIngestionTest extends TestCase
{
    private TelemetryIngestor $ingestor;

    protected function setUp(): void
    {
        $this->ingestor = new TelemetryIngestor(new FastTelemetryValidator());
    }

    #[Test]
    public function it_parses_a_valid_telemetry_event(): void
    {
        $event = $this->ingestor->ingest($this->valid());

        self::assertSame(EventType::TaskCompleted, $event->eventType);
        self::assertSame(480.0, $event->metrics->tokensGenerated);
        self::assertSame('agent-01', $event->identity->agentId);
        self::assertSame('wf-001', $event->identity->workflowId);
        self::assertSame(1_700_000_000_000.0, $event->timestamp);
    }

    #[Test]
    #[DataProvider('eventTypes')]
    public function it_accepts_every_valid_event_type_literal(string $wireValue): void
    {
        $event = $this->ingestor->ingest($this->valid(['eventType' => $wireValue]));

        self::assertSame($wireValue, $event->eventType->value);
    }

    /** @return array<string, array{string}> */
    public static function eventTypes(): array
    {
        return [
            'started' => ['TASK_STARTED'],
            'tool' => ['TOOL_INVOKED'],
            'completed' => ['TASK_COMPLETED'],
            'failed' => ['TASK_FAILED'],
        ];
    }

    #[Test]
    public function it_throws_for_a_malformed_uuid_event_id(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage(TelemetryIngestor::FAILURE_MESSAGE);

        $this->ingestor->ingest($this->valid(['eventId' => 'not-a-uuid']));
    }

    #[Test]
    public function it_throws_for_an_unknown_event_type(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage(TelemetryIngestor::FAILURE_MESSAGE);

        $this->ingestor->ingest($this->valid(['eventType' => 'UNKNOWN_EVENT']));
    }

    #[Test]
    public function a_dropped_event_lands_in_the_dead_letter_list_and_the_pipeline_survives(): void
    {
        try {
            $this->ingestor->ingest($this->valid(['eventId' => 'nope']));
        } catch (ValidationException) {
            // The event is lost; the pipeline is not.
        }

        self::assertCount(1, $this->ingestor->deadLetters());
        self::assertStringContainsString('eventId: expected a UUID string', $this->ingestor->deadLetters()[0]);

        // And the next, well-formed event still goes through.
        $event = $this->ingestor->ingest($this->valid());
        self::assertSame(EventType::TaskCompleted, $event->eventType);
        self::assertCount(1, $this->ingestor->deadLetters());
    }

    #[Test]
    public function it_starts_with_an_empty_dead_letter_list(): void
    {
        self::assertSame([], $this->ingestor->deadLetters());
    }

    #[Test]
    public function it_rejects_a_non_object_payload(): void
    {
        $this->expectException(ValidationException::class);

        $this->ingestor->ingest('not an object');
    }

    #[Test]
    public function it_rejects_a_payload_with_no_metrics_object(): void
    {
        $this->expectException(ValidationException::class);

        $payload = $this->valid();
        unset($payload['metrics']);
        $this->ingestor->ingest($payload);
    }

    #[Test]
    public function it_rejects_a_boolean_metric(): void
    {
        // PHP would happily read `true` as 1; a token counter of `true` is a
        // producer bug, and the boundary is where it should surface.
        $this->expectException(ValidationException::class);

        $payload = $this->valid();
        $payload['metrics']['tokensGenerated'] = true;
        $this->ingestor->ingest($payload);
    }

    /**
     * @param array<string, mixed> $override
     *
     * @return array<string, mixed>
     */
    private function valid(array $override = []): array
    {
        return [
            'eventId' => '123e4567-e89b-12d3-a456-426614174000',
            'agentId' => 'agent-01',
            'workflowId' => 'wf-001',
            'timestamp' => 1_700_000_000_000.0,
            'eventType' => 'TASK_COMPLETED',
            'metrics' => [
                'cpuUsagePercent' => 12.5,
                'memoryConsumedKb' => 256,
                'tokensGenerated' => 480,
                'latencyMs' => 1200,
            ],
            ...$override,
        ];
    }
}
