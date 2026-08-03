<?php

declare(strict_types=1);

namespace AgenticAi\Ch07\ValidationReasoningLoop;

/**
 * The outcome of a run. Implemented by exactly two types.
 *
 * The TypeScript original is a discriminated union
 * (`{ ok: true; plan; results } | { ok: false; error; partial? }`). PHP has no
 * such narrowing on a boolean field, so the union becomes two classes behind
 * one interface — which is the faithful translation, not an extra abstraction:
 * a caller writes `if ($result instanceof LoopSuccess)` and gets exactly the
 * fields that case actually has.
 */
interface LoopResult
{
    public function isOk(): bool;

    /** How many proposals it took (1-based), capped at `maxIterations`. */
    public function iterations(): int;
}
