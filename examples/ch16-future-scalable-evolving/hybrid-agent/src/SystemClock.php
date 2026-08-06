<?php

declare(strict_types=1);

namespace AgenticAi\Ch16\HybridAgent;

use Psr\Clock\ClockInterface;

/**
 * The one impure reading in this example, isolated behind PSR-20 so every test
 * can replace it with a fixed instant.
 */
final readonly class SystemClock implements ClockInterface
{
    public function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }
}
