<?php

declare(strict_types=1);

namespace AgenticAi\Ch03\PatternsSampler;

/**
 * A numbered, aligned step printer (Trace seam). `trace($step, $detail)` prints
 * `[ 3] critic            {"score":78}` — a left-padded index and a
 * right-padded step label — and records the line. Silent mode (used by tests)
 * records without printing.
 */
final class Tracer
{
    /** @var list<TraceLine> */
    public array $lines = [];

    private int $n = 0;

    public function __construct(private readonly bool $silent = false)
    {
    }

    public function trace(string $step, mixed $detail = null): void
    {
        $this->n++;
        $this->lines[] = new TraceLine($this->n, $step, $detail);

        if ($this->silent) {
            return;
        }

        $idx = str_pad((string) $this->n, 2, ' ', STR_PAD_LEFT);
        $label = str_pad($step, 18, ' ', STR_PAD_RIGHT);
        $body = self::render($detail);
        echo rtrim("[{$idx}] {$label}{$body}") . "\n";
    }

    private static function render(mixed $detail): string
    {
        if ($detail === null) {
            return '';
        }
        if (is_string($detail)) {
            return $detail;
        }

        $encoded = json_encode($detail, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return $encoded !== false ? $encoded : '';
    }
}
