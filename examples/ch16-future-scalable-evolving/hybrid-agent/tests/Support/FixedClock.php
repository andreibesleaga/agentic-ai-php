<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch16\HybridAgent\Support;

use Psr\Clock\ClockInterface;

/** A clock that never moves, so a reflection's `at` field is an exact assertion. */
final readonly class FixedClock implements ClockInterface
{
    public const string NOW = '2026-01-15T09:30:00+00:00';

    public function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable(self::NOW);
    }
}
