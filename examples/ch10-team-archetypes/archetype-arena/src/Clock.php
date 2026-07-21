<?php

declare(strict_types=1);

namespace AgenticAi\Ch10\ArchetypeArena;

/**
 * The only source of "now" in this codebase — production uses `SystemClock`,
 * tests inject `FixedClock` with scripted timestamps, so no assertion ever
 * depends on the wall clock. Mirrors TS `Clock` (trace.ts).
 */
interface Clock
{
    /** Monotonic milliseconds (or any consistent unit — only deltas are used). */
    public function now(): float;
}
