<?php

declare(strict_types=1);

namespace AgenticAi\Ch07\ValidationReasoningLoop;

/**
 * A record did not match the schema. Thrown by {@see ExperienceValidator} — at
 * `add()` for a record a caller supplied, and at load time for a record on disk.
 *
 * This is the PHP stand-in for the TypeScript original's
 * `ExperienceSchema.parse(e)` throwing a `ZodError`: the failure happens at the
 * boundary, before anything malformed can reach the tree.
 */
final class InvalidExperienceException extends \InvalidArgumentException implements ExperienceBufferException
{
}
