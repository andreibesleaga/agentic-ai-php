<?php

declare(strict_types=1);

namespace AgenticAi\Ch10\ArchetypeArena;

/**
 * The result of one `Agent::ask()` call. Mirrors TS `AskResult<T>` (agent.ts).
 * PHP has no native generics, but PHPStan's phpDoc `@template` lets `$value`
 * carry the caller's validator's return type through to every call site
 * instead of degrading to `mixed` — the boundary type is narrowed once, in
 * `Agent::ask()`, rather than re-checked by every archetype.
 *
 * @template T
 */
final class AskResult
{
    /**
     * @param T $value
     */
    public function __construct(
        public readonly mixed $value,
        public readonly Usage $usage,
        /** 1 normally, 2 when the first parse failed and the retry succeeded. */
        public readonly int $calls,
    ) {
    }
}
