<?php

declare(strict_types=1);

namespace AgenticAi\Ch05\MemoryData;

/**
 * Production clock — the ONE wall-clock read in this example, and it is only
 * ever reached from `bin/main.php`. No test ever constructs it.
 */
final class SystemClock implements Clock
{
    public function nowMs(): float
    {
        return microtime(true) * 1000.0;
    }
}
