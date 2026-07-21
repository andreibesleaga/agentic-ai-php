<?php

declare(strict_types=1);

namespace AgenticAi\Ch03\PatternsSampler;

/** One recorded step, kept so callers/tests can inspect a run's trace. */
final readonly class TraceLine
{
    public function __construct(
        public int $n,
        public string $step,
        public mixed $detail = null,
    ) {
    }
}
