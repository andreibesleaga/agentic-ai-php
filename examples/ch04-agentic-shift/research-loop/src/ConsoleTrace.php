<?php

declare(strict_types=1);

namespace AgenticAi\Ch04\ResearchLoop;

use Psr\Clock\ClockInterface;

/**
 * Prints `[HH:MM:SS] TAG          body`, matching the TypeScript original's
 * `log()` byte for byte.
 *
 * The clock is a PSR-20 `ClockInterface` constructor argument, so nothing here
 * depends on the wall clock in a test.
 */
final readonly class ConsoleTrace implements Trace
{
    /** The TypeScript pads the tag to 12 columns. */
    public const int TAG_WIDTH = 12;

    public function __construct(private ClockInterface $clock)
    {
    }

    public function log(string $tag, string $body): void
    {
        printf("[%s] %s %s\n", $this->clock->now()->format('H:i:s'), str_pad($tag, self::TAG_WIDTH), $body);
    }
}
