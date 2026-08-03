<?php

declare(strict_types=1);

namespace AgenticAi\Ch05\MemoryData\Validation;

/**
 * The production telemetry path (§5.3): validate with whichever lane is wired
 * in, then build the typed event.
 *
 * Malformed events are recorded in a **dead-letter list** rather than printed,
 * which is what the TypeScript original's `console.error('[Telemetry DLQ] …')`
 * stands in for: a real pipeline routes the event somewhere it can be replayed
 * instead of killing the process. The exception is still raised so the caller
 * knows this event produced nothing — the *pipeline* survives, the event does
 * not.
 */
final class TelemetryIngestor
{
    public const string FAILURE_MESSAGE = 'Telemetry validation failure — event routed to DLQ.';

    private const array METRIC_FIELDS = [
        'cpuUsagePercent',
        'memoryConsumedKb',
        'tokensGenerated',
        'latencyMs',
    ];

    /** @var list<string> */
    private array $deadLetters = [];

    private readonly Values $values;

    public function __construct(private readonly TelemetryValidator $validator)
    {
        $this->values = new Values();
    }

    /**
     * @throws ValidationException when the event does not match the contract
     */
    public function ingest(mixed $raw): AgentTelemetryEvent
    {
        $errors = $this->validator->check($raw);
        if ($errors !== [] || !is_array($raw)) {
            $this->deadLetters[] = implode('; ', $errors);

            throw new ValidationException(self::FAILURE_MESSAGE);
        }

        return $this->hydrate($raw);
    }

    /**
     * Events the pipeline dropped, newest last. In production this is the
     * queue a replay job drains.
     *
     * @return list<string>
     */
    public function deadLetters(): array
    {
        return $this->deadLetters;
    }

    /**
     * `EventType::from()` cannot throw here — the validator has already proved
     * the value is one of the four.
     *
     * @param array<mixed, mixed> $raw
     */
    private function hydrate(array $raw): AgentTelemetryEvent
    {
        $metrics = $raw['metrics'] ?? null;
        if (!is_array($metrics)) {
            throw new \LogicException('metrics passed validation but is not an object');
        }

        [$cpu, $memory, $tokens, $latency] = array_map(
            fn (string $field): float => $this->values->number($metrics, $field),
            self::METRIC_FIELDS,
        );

        return new AgentTelemetryEvent(
            identity: new EventIdentity(
                eventId: $this->values->text($raw, 'eventId'),
                agentId: $this->values->text($raw, 'agentId'),
                workflowId: $this->values->text($raw, 'workflowId'),
            ),
            timestamp: $this->values->number($raw, 'timestamp'),
            eventType: EventType::from($this->values->text($raw, 'eventType')),
            metrics: new AgentMetrics($cpu, $memory, $tokens, $latency),
        );
    }
}
