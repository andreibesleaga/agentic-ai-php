<?php

declare(strict_types=1);

namespace AgenticAi\Ch10\ArchetypeArena;

/** Production clock — monotonic milliseconds via `hrtime()`. Mirrors TS `systemClock`. */
final class SystemClock implements Clock
{
    public function now(): float
    {
        return hrtime(true) / 1_000_000;
    }
}
