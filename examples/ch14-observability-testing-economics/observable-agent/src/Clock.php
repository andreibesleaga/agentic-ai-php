<?php

declare(strict_types=1);

namespace AgenticAi\Ch14\ObservableAgent;

/**
 * The injectable clock.
 *
 * The wall-clock guardrail is the one guard whose trigger a test cannot
 * script through the model, so it is the one that most needs a clock it can
 * drive. Production wires {@see MonotonicClock}; tests wire
 * {@see FixedClock} and advance it by hand, so no assertion in this project
 * waits for real time to pass.
 */
interface Clock
{
    /** Milliseconds. Monotonically non-decreasing. */
    public function nowMs(): float;
}
