<?php

declare(strict_types=1);

namespace AgenticAi\Ch07\ValidationReasoningLoop;

/**
 * Either a step threw, or the iteration ceiling was reached.
 *
 * `$partial` holds whatever had already succeeded — the TypeScript original's
 * `partial` field — because a half-finished plan is information, not garbage.
 * `$rejection` is set only in the ceiling case, and names the last reason the
 * proposer was refused.
 */
final readonly class LoopFailure implements LoopResult
{
    /** @param list<mixed> $partial results of the steps that did succeed */
    public function __construct(
        public string $error,
        private int $iterations,
        public array $partial = [],
        public ?Rejection $rejection = null,
    ) {
    }

    public function isOk(): bool
    {
        return false;
    }

    public function iterations(): int
    {
        return $this->iterations;
    }
}
