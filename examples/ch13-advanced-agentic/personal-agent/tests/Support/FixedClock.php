<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch13\PersonalAgent\Support;

use AgenticAi\Ch13\PersonalAgent\MillisecondClock;

/**
 * A clock a test drives by hand.
 *
 * Every duration in this example — span timings, the wall-clock budget — is
 * measured against a {@see MillisecondClock}, so with this one injected no
 * assertion depends on how fast the machine is and no test ever sleeps.
 */
final class FixedClock implements MillisecondClock
{
    public function __construct(private float $now = 0.0)
    {
    }

    public function nowMs(): float
    {
        return $this->now;
    }

    public function advance(float $ms): void
    {
        $this->now += $ms;
    }
}
