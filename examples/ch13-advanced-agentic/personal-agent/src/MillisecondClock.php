<?php

declare(strict_types=1);

namespace AgenticAi\Ch13\PersonalAgent;

/**
 * A clock that reports elapsed milliseconds.
 *
 * Not PSR-20: that interface answers "what time is it?" with a
 * `DateTimeImmutable`, and everything here — a span duration, a wall-clock
 * budget — asks "how long since?". A monotonic counter is the right primitive
 * for that and an NTP correction cannot make it run backwards.
 *
 * It exists as an interface for one reason: {@see Budget} and {@see Telemetry}
 * are the two classes in this example that could otherwise depend on real time,
 * and every assertion about them would then depend on how fast the machine is.
 */
interface MillisecondClock
{
    /** Milliseconds since an arbitrary, fixed epoch. Only differences mean anything. */
    public function nowMs(): float;
}
