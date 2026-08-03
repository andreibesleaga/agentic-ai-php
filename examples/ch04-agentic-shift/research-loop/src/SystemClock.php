<?php

declare(strict_types=1);

namespace AgenticAi\Ch04\ResearchLoop;

use Psr\Clock\ClockInterface;

/** Wall-clock PSR-20 clock. Built at the edge; never read in an assertion. */
final readonly class SystemClock implements ClockInterface
{
    public function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }
}
