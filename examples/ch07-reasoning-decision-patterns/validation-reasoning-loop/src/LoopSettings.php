<?php

declare(strict_types=1);

namespace AgenticAi\Ch07\ValidationReasoningLoop;

/**
 * The loop's dials, with the TypeScript original's defaults.
 *
 * `maxIterations` is what makes the loop terminate rather than argue with
 * itself forever; `scoreThreshold` is the bar gate 3 applies. Both are the
 * numbers printed in §7.8.
 */
final readonly class LoopSettings
{
    public const int DEFAULT_MAX_ITERATIONS = 5;
    public const float DEFAULT_SCORE_THRESHOLD = 0.66;

    /** @param list<string> $required tools the task demands (TS `ctx.required`) */
    public function __construct(
        public array $required = [],
        public int $maxIterations = self::DEFAULT_MAX_ITERATIONS,
        public float $scoreThreshold = self::DEFAULT_SCORE_THRESHOLD,
        public Clock $clock = new SystemClock(),
    ) {
    }
}
