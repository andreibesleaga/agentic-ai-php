<?php

declare(strict_types=1);

namespace AgenticAi\Ch07\ValidationReasoningLoop;

use Random\Engine\Mt19937;
use Random\IntervalBoundary;

/**
 * PHP 8.2+'s `\Random\Randomizer`, with an optional seed.
 *
 * With a seed it uses Mt19937 and is perfectly reproducible — that is what the
 * demo in `bin/main.php` uses, so its output is identical on every run. Without
 * one it uses the platform CSPRNG, which is what a real replay buffer wants.
 */
final readonly class NativeRandomizer implements Randomizer
{
    private \Random\Randomizer $engine;

    public function __construct(?int $seed = null)
    {
        $this->engine = new \Random\Randomizer(
            $seed === null ? null : new Mt19937($seed),
        );
    }

    public function nextFloat(): float
    {
        // ClosedOpen == [0, 1), matching JavaScript's Math.random().
        return $this->engine->getFloat(0.0, 1.0, IntervalBoundary::ClosedOpen);
    }
}
