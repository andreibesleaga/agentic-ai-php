<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use Psr\Clock\ClockInterface;

/**
 * The wall clock, reachable from exactly one place.
 *
 * Every timestamp in this project arrives through an injected PSR-20 clock, so
 * no assertion in the suite depends on when it ran. This implementation is the
 * only line that reads the real time; the tests pass a frozen one.
 */
final readonly class SystemClock implements ClockInterface
{
    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }
}
