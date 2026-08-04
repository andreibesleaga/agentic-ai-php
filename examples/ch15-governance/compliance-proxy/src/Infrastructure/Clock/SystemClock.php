<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Infrastructure\Clock;

use DateTimeImmutable;
use DateTimeZone;
use Psr\Clock\ClockInterface;

/**
 * The wall clock, UTC — used only for the human-readable audit `timestamp`.
 *
 * Separate from {@see \AgenticAi\Ch15\ComplianceProxy\Domain\Clock} on purpose:
 * one answers "how long ago?" (monotonic, for windows) and this one answers
 * "when?" (wall time, for the record). PSR-20 covers the second job, so this
 * implements the standard interface rather than inventing a third.
 */
final class SystemClock implements ClockInterface
{
    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }
}
