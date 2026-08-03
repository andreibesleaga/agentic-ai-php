<?php

declare(strict_types=1);

namespace AgenticAi\Ch07\ValidationReasoningLoop;

/**
 * A proposed plan did not match the schema — the PHP stand-in for
 * `PlanSchema.safeParse(candidate)` returning `{ success: false }`.
 *
 * Thrown by {@see PlanParser} and caught by {@see PlanGate}, which converts it
 * into a `schema-invalid` rejection. It never escapes the loop: a model
 * proposing nonsense is an expected event, not an error condition.
 */
final class InvalidPlanException extends \InvalidArgumentException implements ValidationReasoningLoopException
{
}
