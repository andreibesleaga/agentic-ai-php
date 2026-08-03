<?php

declare(strict_types=1);

namespace AgenticAi\Ch05\MemoryData\Memory;

use AgenticAi\Ch05\MemoryData\MemoryDataException;

/**
 * Two vectors of different lengths were compared. In a real vault this means
 * embeddings from two different models got mixed in the same collection — a
 * bug worth crashing on, never worth silently zero-padding.
 */
final class DimensionMismatchException extends \Exception implements MemoryDataException
{
}
