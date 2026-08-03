<?php

declare(strict_types=1);

namespace AgenticAi\Ch05\MemoryData\Validation;

use AgenticAi\Ch05\MemoryData\MemoryDataException;

/**
 * Raised at a probabilistic/deterministic boundary when the data crossing it
 * does not match the contract — either an LLM's structured output or a
 * telemetry event. The message is written to be fed straight back to the model
 * so it can self-correct on the next turn (§5.3).
 */
final class ValidationException extends \Exception implements MemoryDataException
{
}
