<?php

declare(strict_types=1);

namespace AgenticAi\Ch07\ValidationReasoningLoop;

/**
 * How an episode ended. The TypeScript original models this as
 * `z.enum(["success", "failure"])`; a backed enum is the PHP equivalent and
 * gives the same guarantee for free — there is no third value, and the wire
 * format is unchanged.
 */
enum Outcome: string
{
    case Success = 'success';
    case Failure = 'failure';
}
