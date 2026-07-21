<?php

declare(strict_types=1);

namespace AgenticAi\Ch03\PatternsSampler;

/** Production clock — wall-clock backed but never read in test assertions. */
final class RealClock implements Clock
{
    public function nowMs(): float
    {
        return microtime(true) * 1000.0;
    }
}
