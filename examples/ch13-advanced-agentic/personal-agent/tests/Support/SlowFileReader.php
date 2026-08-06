<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch13\PersonalAgent\Support;

use AgenticAi\Ch13\PersonalAgent\FileReader;

/**
 * A filesystem that takes a configurable amount of the run's time budget.
 *
 * It moves the injected clock instead of blocking, which is how the wall-clock
 * cap is tested to the millisecond in a suite that never sleeps.
 */
final readonly class SlowFileReader implements FileReader
{
    public function __construct(
        private FixedClock $clock,
        private float $costMs,
        private string $contents = 'x',
    ) {
    }

    public function readTextFile(string $path): string
    {
        $this->clock->advance($this->costMs);

        return $this->contents;
    }
}
