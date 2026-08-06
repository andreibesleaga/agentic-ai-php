<?php

declare(strict_types=1);

namespace AgenticAi\Ch14\ObservableAgent\Tracing;

use OpenTelemetry\API\Trace\SpanInterface;
use OpenTelemetry\API\Trace\StatusCode;

/**
 * One unit of work — a thin adapter over an OpenTelemetry span.
 *
 * Why an adapter at all, rather than handing `API\SpanInterface` to the loop?
 * Two reasons, both about what the chapter can then guarantee:
 *
 * - **The end timestamp comes from the injected clock.** `end()` here asks
 *   {@see Tracer::finish()} for the time instead of letting the SDK read its
 *   own global clock. That is what keeps the whole suite deterministic without
 *   touching `Clock::setDefault()`.
 * - **`end()` is idempotent, and cheap to call twice.** The loop returns early
 *   from several places; the SDK's own `end()` is also idempotent, but the
 *   clock read and the stack pop in front of it are not, so the guard belongs
 *   on this side.
 *
 * `succeed()` / `fail()` are the two `setStatus()` calls this chapter makes,
 * named for what they mean at the call site. The value types are narrowed to
 * scalars: OTel accepts arrays too, and an agent that can put an array on a
 * span is one refactor away from putting a message list on one (§14.2.3).
 */
final class Span
{
    private bool $ended = false;

    public function __construct(
        private readonly SpanInterface $otel,
        private readonly Tracer $tracer,
    ) {
    }

    /** @param non-empty-string $key */
    public function setAttribute(string $key, string|int|float|bool $value): self
    {
        $this->otel->setAttribute($key, $value);

        return $this;
    }

    /**
     * @param non-empty-string                     $name
     * @param array<string, string|int|float|bool> $attributes
     */
    public function addEvent(string $name, array $attributes = []): self
    {
        $this->otel->addEvent($name, $attributes, $this->tracer->nowNanos());

        return $this;
    }

    /** The OTel `setStatus(StatusCode::STATUS_OK)`. */
    public function succeed(): self
    {
        $this->otel->setStatus(StatusCode::STATUS_OK);

        return $this;
    }

    /** The OTel `setStatus(StatusCode::STATUS_ERROR, $message)`. */
    public function fail(string $message): self
    {
        $this->otel->setStatus(StatusCode::STATUS_ERROR, $message);

        return $this;
    }

    /** Ends the span, which is what hands it to the processor and the exporter. */
    public function end(): void
    {
        if ($this->ended) {
            return;
        }
        $this->ended = true;
        $this->otel->end($this->tracer->finish());
    }
}
