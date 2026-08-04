<?php

declare(strict_types=1);

namespace AgenticAi\Ch12\EnterpriseTelemetry;

/**
 * The production clock, and the one impure line in this example.
 *
 * `TELEMETRY_FAKE_NOW` pins the reading so a spawned server subprocess produces
 * an exactly assertable payload; unset, it behaves like the TypeScript
 * original's `new Date().toISOString()`. The Python port carries the same
 * environment variable, so all three versions agree on how to be made
 * deterministic.
 */
final class EnvClock implements Clock
{
    public const string FAKE_NOW_ENV_VAR = 'TELEMETRY_FAKE_NOW';

    /** JavaScript's `Date#toISOString()` format: milliseconds, `Z` suffix. */
    private const string ISO_8601_MILLIS = 'Y-m-d\TH:i:s.v\Z';

    public function nowIso(): string
    {
        $fake = getenv(self::FAKE_NOW_ENV_VAR);
        if (is_string($fake) && $fake !== '') {
            return $fake;
        }

        // The single wall-clock read in the whole example, deliberately at the
        // edge so nothing below it has to know a clock exists.
        return (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format(self::ISO_8601_MILLIS);
    }
}
