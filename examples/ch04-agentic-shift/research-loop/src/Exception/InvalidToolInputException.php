<?php

declare(strict_types=1);

namespace AgenticAi\Ch04\ResearchLoop\Exception;

/**
 * The model asked to run `web_search` with arguments that violate the tool's
 * contract (the ACI boundary). The PHP counterpart of the TypeScript
 * original's `ZodError`: execution is refused *before* the tool runs.
 */
final class InvalidToolInputException extends \InvalidArgumentException implements ResearchLoopError
{
}
