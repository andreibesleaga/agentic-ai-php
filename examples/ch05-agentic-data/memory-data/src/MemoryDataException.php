<?php

declare(strict_types=1);

namespace AgenticAi\Ch05\MemoryData;

/**
 * Marker interface for every error this example raises on purpose.
 *
 * An interface rather than an abstract base class: a caller can still write
 * `catch (MemoryDataException $e)` and be sure it caught *our* failure, but
 * each concrete exception is free to extend whichever SPL class describes it
 * best, and the hierarchy stays one level deep. This is the common PHP
 * library idiom for exactly this problem.
 *
 * Nothing here ever swallows a `\Throwable`; the single place that catches
 * broadly is the LLM seam's third arm, and it says so in a comment.
 */
interface MemoryDataException extends \Throwable
{
}
