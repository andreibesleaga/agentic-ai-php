<?php

declare(strict_types=1);

namespace AgenticAi\Ch10\ArchetypeArena;

/**
 * The result of one `Agent::ask()` call. Mirrors TS `AskResult<T>` (agent.ts).
 * `$value` is whatever the caller's validator returned (PHP has no generics).
 */
final class AskResult
{
    public function __construct(
        public readonly mixed $value,
        public readonly Usage $usage,
        /** 1 normally, 2 when the first parse failed and the retry succeeded. */
        public readonly int $calls,
    ) {
    }
}
