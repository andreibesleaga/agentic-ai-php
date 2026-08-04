<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch12\EnterpriseTelemetry\Support;

use AgenticAi\Ch12\EnterpriseTelemetry\Clock;

/**
 * The test clock: one instant, forever. Pinning `lastSeenAt` is what lets these
 * tests assert the tool's JSON payload byte for byte instead of field by field.
 */
final readonly class FixedClock implements Clock
{
    public const string NOW = '2026-01-15T09:30:00Z';

    public function __construct(private string $iso = self::NOW)
    {
    }

    public function nowIso(): string
    {
        return $this->iso;
    }
}
