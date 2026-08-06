<?php

declare(strict_types=1);

namespace Tests\Support;

use DateTimeImmutable;
use Psr\Clock\ClockInterface;

/**
 * A clock that never moves. Every timestamp this suite asserts on is a value
 * the suite itself chose — there is no `now()` anywhere in the assertions.
 */
final readonly class FixedClock implements ClockInterface
{
    public const string INSTANT = '2026-03-01T09:30:00+00:00';

    public function __construct(private string $instant = self::INSTANT)
    {
    }

    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable($this->instant);
    }
}
