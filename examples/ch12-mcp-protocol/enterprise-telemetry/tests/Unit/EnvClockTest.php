<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch12\EnterpriseTelemetry\Unit;

use AgenticAi\Ch12\EnterpriseTelemetry\EnvClock;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The clock seam and the `TELEMETRY_FAKE_NOW` escape hatch the Python port also
 * carries, so a spawned server in any of the three languages can be pinned the
 * same way.
 */
final class EnvClockTest extends TestCase
{
    private ?string $original = null;

    protected function setUp(): void
    {
        $existing = getenv(EnvClock::FAKE_NOW_ENV_VAR);
        $this->original = is_string($existing) ? $existing : null;
    }

    protected function tearDown(): void
    {
        if ($this->original === null) {
            putenv(EnvClock::FAKE_NOW_ENV_VAR);

            return;
        }
        putenv(EnvClock::FAKE_NOW_ENV_VAR . '=' . $this->original);
    }

    #[Test]
    public function it_returns_the_pinned_instant_when_the_env_var_is_set(): void
    {
        putenv(EnvClock::FAKE_NOW_ENV_VAR . '=2026-01-15T09:30:00Z');

        self::assertSame('2026-01-15T09:30:00Z', (new EnvClock())->nowIso());
    }

    #[Test]
    public function it_falls_back_to_a_utc_instant_when_the_env_var_is_absent(): void
    {
        putenv(EnvClock::FAKE_NOW_ENV_VAR);

        $now = (new EnvClock())->nowIso();

        // Shape only — asserting the value would be asserting the wall clock.
        self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{3}Z$/', $now);
    }

    #[Test]
    public function an_empty_env_var_is_treated_as_absent(): void
    {
        putenv(EnvClock::FAKE_NOW_ENV_VAR . '=');

        self::assertStringEndsWith('Z', (new EnvClock())->nowIso());
    }
}
