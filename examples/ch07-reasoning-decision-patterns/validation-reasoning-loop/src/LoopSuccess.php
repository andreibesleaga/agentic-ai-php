<?php

declare(strict_types=1);

namespace AgenticAi\Ch07\ValidationReasoningLoop;

/** A plan cleared every gate and every one of its steps ran. */
final readonly class LoopSuccess implements LoopResult
{
    /** @param list<mixed> $results one entry per step, in step order */
    public function __construct(
        public Plan $plan,
        public array $results,
        private int $iterations,
    ) {
    }

    public function isOk(): bool
    {
        return true;
    }

    public function iterations(): int
    {
        return $this->iterations;
    }
}
