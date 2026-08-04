<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Infrastructure\Clock;

use DateTimeImmutable;
use DateTimeZone;
use Psr\Clock\ClockInterface;

/**
 * A wall clock stopped at a fixed instant, so an audit `timestamp` can be
 * asserted exactly instead of "is a non-empty string".
 */
final readonly class FrozenClock implements ClockInterface
{
    private DateTimeImmutable $instant;

    public function __construct(string $iso8601 = '2026-01-01T00:00:00.000Z')
    {
        $this->instant = new DateTimeImmutable($iso8601, new DateTimeZone('UTC'));
    }

    public function now(): DateTimeImmutable
    {
        return $this->instant;
    }
}
