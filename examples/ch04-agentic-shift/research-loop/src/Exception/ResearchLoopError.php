<?php

declare(strict_types=1);

namespace AgenticAi\Ch04\ResearchLoop\Exception;

/**
 * The per-example error base. It is an *interface* rather than an abstract
 * class so that each concrete error can still extend the most accurate SPL
 * exception (`RuntimeException`, `InvalidArgumentException`, …) while callers
 * keep a single type to catch:
 *
 *     catch (ResearchLoopError $e) { ... }
 *
 * (The older equivalent is a `ResearchLoopException extends RuntimeException`
 * base class; the marker interface keeps the inheritance chain one level
 * shallower, which the repo's PHPMD ruleset enforces.)
 */
interface ResearchLoopError extends \Throwable
{
}
