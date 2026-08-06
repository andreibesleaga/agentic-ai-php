<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure;

use DateTimeZone;
use Psr\Clock\ClockInterface;

/**
 * `2026-02-25T00:00:00.000Z` — JavaScript's `new Date().toISOString()` shape.
 *
 * Report timestamps are compared against the TypeScript original's output, so
 * the format is fixed at exactly three fractional digits and a literal `Z`,
 * not PHP's default `+00:00`.
 */
final readonly class IsoTimestamp
{
    public const string FORMAT = 'Y-m-d\TH:i:s.v\Z';

    public function __construct(private ClockInterface $clock)
    {
    }

    public function now(): string
    {
        return $this->clock->now()->setTimezone(new DateTimeZone('UTC'))->format(self::FORMAT);
    }
}
