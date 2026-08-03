<?php

declare(strict_types=1);

namespace AgenticAi\Ch07\ValidationReasoningLoop;

/**
 * The persistence file exists but is not a JSON array of slots.
 *
 * The TypeScript original lets `JSON.parse` throw whatever it likes here; a
 * named type says what actually went wrong, which matters because the file is
 * the one piece of state that outlives the process.
 */
final class CorruptBufferFileException extends \RuntimeException implements ExperienceBufferException
{
}
