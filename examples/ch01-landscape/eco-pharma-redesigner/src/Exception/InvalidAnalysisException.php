<?php

declare(strict_types=1);

namespace AgenticAi\Ch01\EcoPharmaRedesigner\Exception;

/**
 * The model's JSON did not satisfy the schema the next agent depends on.
 *
 * This is the whole point of the example: nothing crosses between agents
 * untyped, so a hallucinated shape fails **at the seam** rather than three
 * calls later. The zod equivalent in the TypeScript original is `generateObject`
 * throwing before the caller ever sees the object.
 */
final class InvalidAnalysisException extends \RuntimeException implements EcoPharmaError
{
}
