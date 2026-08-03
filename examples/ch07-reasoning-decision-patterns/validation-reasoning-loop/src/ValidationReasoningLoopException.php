<?php

declare(strict_types=1);

namespace AgenticAi\Ch07\ValidationReasoningLoop;

/**
 * The per-example exception marker: everything this example's own code throws
 * implements it, so a caller can catch this example and nothing else.
 *
 * The vendored Chapter 6 buffer keeps its own marker
 * ({@see ExperienceBufferException}) — that is the price, and the point, of
 * vendoring rather than sharing.
 */
interface ValidationReasoningLoopException extends \Throwable
{
}
