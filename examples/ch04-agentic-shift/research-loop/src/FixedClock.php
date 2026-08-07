<?php

declare(strict_types=1);

namespace AgenticAi\Ch04\ResearchLoop;

use Psr\Clock\ClockInterface;

/**
 * A clock frozen at a fixed past instant, so trace output is byte-stable in
 * tests. No assertion in this example depends on the wall clock.
 */
final readonly class FixedClock implements ClockInterface
{
    public const string DEFAULT_INSTANT = '2026-01-15T09:41:07+00:00';

    public function __construct(private \DateTimeImmutable $instant = new \DateTimeImmutable(self::DEFAULT_INSTANT))
    {
    }

    public function now(): \DateTimeImmutable
    {
        return $this->instant;
    }
}
