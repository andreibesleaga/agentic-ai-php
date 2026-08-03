<?php

declare(strict_types=1);

namespace AgenticAi\Ch07\ValidationReasoningLoop;

/**
 * Epoch milliseconds — JavaScript's `Date.now()`.
 *
 * The TypeScript original calls `Date.now()` inline when it writes a
 * reflection, which puts the wall clock inside both the record id and the `ts`
 * field. Injecting it is the house rule, and here it also makes the reflection
 * ids assertable.
 */
interface Clock
{
    public function nowMs(): int;
}
