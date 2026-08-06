<?php

declare(strict_types=1);

namespace AgenticAi\Ch13\PersonalAgent;

/**
 * One OTel-shaped span: a name, flat attributes, a duration. Port of the
 * TypeScript `Span` interface, and the shape Chapter 14 replaces with a real
 * OpenTelemetry span without touching a single call site.
 */
final readonly class Span
{
    /** @param array<string, scalar|null> $attrs flat by design — spans are not a log format */
    public function __construct(
        public string $name,
        public array $attrs,
        public float $ms,
    ) {
    }

    /** The emitted line's payload: `{"span": …, "attrs": {…}, "ms": …}`. */
    public function toJson(): string
    {
        return json_encode(
            ['span' => $this->name, 'attrs' => $this->attrs, 'ms' => $this->ms],
            \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR,
        );
    }
}
