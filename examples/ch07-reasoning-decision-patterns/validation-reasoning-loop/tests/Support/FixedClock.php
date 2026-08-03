<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch07\ValidationReasoningLoop\Support;

use AgenticAi\Ch07\ValidationReasoningLoop\Clock;

/**
 * A clock that never moves, so reflection ids and `ts` fields are assertable.
 * The TypeScript original calls `Date.now()` inline and cannot do this.
 */
final readonly class FixedClock implements Clock
{
    public const int NOW_MS = 1_700_000_000_000;

    public function __construct(private int $nowMs = self::NOW_MS)
    {
    }

    public function nowMs(): int
    {
        return $this->nowMs;
    }
}
