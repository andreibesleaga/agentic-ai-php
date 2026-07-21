<?php

declare(strict_types=1);

namespace AgenticAi\Ch10\ArchetypeArena;

/**
 * Deterministic clock for tests. Returns the scripted timestamps in order;
 * once the script is exhausted it repeats the final value (so a run that
 * calls `now()` more often than expected still never throws or drifts).
 * Mirrors TS `FakeClock` (trace.ts) — renamed `FixedClock` per the PHP port spec.
 */
final class FixedClock implements Clock
{
    private int $i = 0;

    /** @var list<float> */
    private array $times;

    /** @param list<float> $times */
    public function __construct(array $times)
    {
        if ($times === []) {
            throw new \InvalidArgumentException('FixedClock needs at least one timestamp');
        }
        $this->times = array_values($times);
    }

    public function now(): float
    {
        $t = $this->times[min($this->i, count($this->times) - 1)];
        $this->i++;

        return $t;
    }
}
