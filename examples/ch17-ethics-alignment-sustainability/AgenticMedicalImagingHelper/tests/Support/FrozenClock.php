<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\Support;

use DateTimeImmutable;
use Psr\Clock\ClockInterface;

/**
 * Every timestamp in the offline suite. No test reads the wall clock, so no
 * assertion in this example can fail because of when it ran.
 */
final readonly class FrozenClock implements ClockInterface
{
    public const string FIXED_NOW = '2026-02-25T00:00:00.000Z';

    public function __construct(private string $instant = '2026-02-25T00:00:00.000+00:00')
    {
    }

    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable($this->instant);
    }
}
