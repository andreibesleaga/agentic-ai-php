<?php

declare(strict_types=1);

namespace AgenticAi\Ch07\ValidationReasoningLoop;

/**
 * The single source of randomness in this example, behind an interface.
 *
 * The TypeScript original calls `Math.random()` inline inside `sample()`, which
 * makes its own sampling test statistical ("high should be selected ~10x more
 * often"). Injecting the draw instead lets a test hand the buffer an exact
 * sequence and assert on exact slots — and it is the house rule: no bare
 * randomness in logic.
 */
interface Randomizer
{
    /** A draw in [0, 1) — the same interval as JavaScript's `Math.random()`. */
    public function nextFloat(): float;
}
