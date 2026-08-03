<?php

declare(strict_types=1);

namespace AgenticAi\Ch05\MemoryData;

/**
 * The injectable clock.
 *
 * Everything in this example that depends on *when* something happened — the
 * `createdAt` stamp on a memory, the recency-decay term, the ingestion
 * timestamp, telemetry latency — reads time through this interface instead of
 * calling the wall clock inline. Production wires {@see SystemClock}; every
 * test wires {@see FixedClock} with a hard-coded past instant, so not one
 * assertion in this project depends on the wall clock.
 *
 * The unit is **Unix milliseconds**, matching the TypeScript original's
 * `Date.now()`, so the decay formula's `age / 1000` stays literally identical.
 */
interface Clock
{
    /** Unix milliseconds. */
    public function nowMs(): float;
}
