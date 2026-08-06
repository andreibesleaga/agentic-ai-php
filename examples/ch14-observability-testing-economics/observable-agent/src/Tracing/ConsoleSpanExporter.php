<?php

declare(strict_types=1);

namespace AgenticAi\Ch14\ObservableAgent\Tracing;

use OpenTelemetry\SDK\Trace\Behavior\SpanExporterTrait;
use OpenTelemetry\SDK\Trace\SpanDataInterface;
use OpenTelemetry\SDK\Trace\SpanExporterInterface;

/**
 * The chapter's exporter: one indented, human-readable line per finished span.
 *
 * ```
 *   [.] agent.plan (0.1ms) agent.iteration=0 gen_ai.request.model=… gen_ai.usage.output_tokens=43
 * [+] agent.execute (0.3ms) agent.goal_length=71 agent.decision=final_answer
 * ```
 *
 * **Why not the SDK's `ConsoleSpanExporter`.** It exists and it works, but it
 * prints a JSON dump of every span — trace ids, resource attributes, scope,
 * epoch nanoseconds. That is the right default for a debugging tool and the
 * wrong one for a page in a book, where the reader has to see the *shape* of a
 * trace at a glance. Implementing `SpanExporterInterface` is about fifty lines
 * and is a better teaching artifact than a hand-rolled tracer was: it is the
 * actual extension point, so the same class could ship spans to a collector,
 * and swapping it for the OTLP exporter changes one constructor argument.
 *
 * `silent: true` records without printing — what every test uses, and what the
 * SDK's `InMemoryExporter` would do. It is the same class here so that the
 * recording the suite asserts against is the recording the CLI counts.
 *
 * The exporter never sees anything the loop did not put on a span, so the
 * §14.2.3 privacy default holds by construction: this class renders attributes,
 * it cannot invent them.
 */
final class ConsoleSpanExporter implements SpanExporterInterface
{
    use SpanExporterTrait;

    private const float NANOS_PER_MS = 1_000_000.0;

    private const string INDENT = '  ';

    /** @var list<SpanDataInterface> */
    private array $exported = [];

    /** @var array<string, int> span id => nesting depth, from the tracer */
    private array $depths = [];

    public function __construct(private readonly bool $silent = false)
    {
    }

    /**
     * How deep a span sits, told to us by {@see Tracer::start()}.
     *
     * A `SpanData` carries its parent's *id* but not a nesting level, and the
     * parent has not been exported yet when its children print — children end
     * first. The tracer knows the level at start, so it says so.
     */
    public function nestAt(string $spanId, int $depth): void
    {
        $this->depths[$spanId] = $depth;
    }

    /** @return list<SpanDataInterface> */
    public function spans(): array
    {
        return $this->exported;
    }

    public function span(string $name): ?SpanDataInterface
    {
        foreach ($this->exported as $span) {
            if ($span->getName() === $name) {
                return $span;
            }
        }

        return null;
    }

    /** @param iterable<SpanDataInterface> $spans */
    #[\Override]
    protected function doExport(iterable $spans): bool
    {
        foreach ($spans as $span) {
            $spanId = $span->getSpanId();
            $depth = $this->depths[$spanId] ?? 0;
            unset($this->depths[$spanId]);
            $this->exported[] = $span;

            if (!$this->silent) {
                echo $this->render($span, $depth) . "\n";
            }
        }

        return true;
    }

    private function render(SpanDataInterface $span, int $depth): string
    {
        $line = sprintf(
            '%s[%s] %s (%.1fms)',
            str_repeat(self::INDENT, $depth),
            SpanStatus::from($span->getStatus()->getCode())->glyph(),
            $span->getName(),
            ($span->getEndEpochNanos() - $span->getStartEpochNanos()) / self::NANOS_PER_MS,
        );

        /** @var array<array-key, mixed> $attributes */
        $attributes = $span->getAttributes()->toArray();
        $detail = $this->pairs($attributes);
        foreach ($span->getEvents() as $event) {
            $detail[] = 'event=' . $event->getName();
        }
        if ($span->getStatus()->getDescription() !== '') {
            $detail[] = 'status=' . $span->getStatus()->getDescription();
        }

        return $detail === [] ? $line : $line . ' ' . implode(' ', $detail);
    }

    /**
     * @param array<array-key, mixed> $attributes
     *
     * @return list<string>
     */
    private function pairs(array $attributes): array
    {
        $pairs = [];
        foreach ($attributes as $key => $value) {
            $pairs[] = $key . '=' . $this->scalar($value);
        }

        return $pairs;
    }

    /** Only scalars ever reach a span here; the last arm keeps the renderer total. */
    private function scalar(mixed $value): string
    {
        return match (true) {
            is_bool($value) => var_export($value, true),
            is_scalar($value) => (string) $value,
            default => get_debug_type($value),
        };
    }
}
