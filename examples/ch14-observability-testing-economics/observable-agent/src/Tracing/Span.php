<?php

declare(strict_types=1);

namespace AgenticAi\Ch14\ObservableAgent\Tracing;

/**
 * One unit of work, with a name, a duration, attributes, events and a status.
 *
 * The surface is deliberately the slice of the OpenTelemetry span API this
 * chapter uses — `setAttribute`, `addEvent`, `setStatus`, `end` — so the
 * mental model transfers unchanged to a real SDK. See {@see Tracer} for why
 * this is hand-rolled rather than imported.
 *
 * A span records; it does not print. {@see Tracer::finish()} decides what to
 * emit, which is what lets the whole suite run with tracing on and silent.
 */
final class Span
{
    /** @var array<string, string|int|float|bool> */
    private array $attributes = [];

    /** @var list<SpanEvent> */
    private array $events = [];

    private SpanStatus $status = SpanStatus::Unset;

    private string $statusMessage = '';

    private ?float $endedMs = null;

    public function __construct(
        public readonly string $name,
        public readonly int $depth,
        public readonly float $startedMs,
        private readonly Tracer $tracer,
    ) {
    }

    public function setAttribute(string $key, string|int|float|bool $value): self
    {
        $this->attributes[$key] = $value;

        return $this;
    }

    /** @param array<string, string|int|float|bool> $attributes */
    public function addEvent(string $name, array $attributes = []): self
    {
        $this->events[] = new SpanEvent($name, $attributes);

        return $this;
    }

    /** The OTel `setStatus({code: OK})`. */
    public function succeed(): self
    {
        $this->status = SpanStatus::Ok;

        return $this;
    }

    /** The OTel `setStatus({code: ERROR, message})`. */
    public function fail(string $message): self
    {
        $this->status = SpanStatus::Error;
        $this->statusMessage = $message;

        return $this;
    }

    /** Idempotent, because a guard that returns early must not double-close. */
    public function end(): void
    {
        if ($this->endedMs !== null) {
            return;
        }
        $this->endedMs = $this->tracer->finish($this);
    }

    public function durationMs(): float
    {
        return ($this->endedMs ?? $this->startedMs) - $this->startedMs;
    }

    public function status(): SpanStatus
    {
        return $this->status;
    }

    public function statusMessage(): string
    {
        return $this->statusMessage;
    }

    /** @return array<string, string|int|float|bool> */
    public function attributes(): array
    {
        return $this->attributes;
    }

    /** @return list<SpanEvent> */
    public function events(): array
    {
        return $this->events;
    }

    public function hasEvent(string $name): bool
    {
        foreach ($this->events as $event) {
            if ($event->name === $name) {
                return true;
            }
        }

        return false;
    }
}
