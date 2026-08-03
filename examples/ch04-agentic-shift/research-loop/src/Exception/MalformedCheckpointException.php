<?php

declare(strict_types=1);

namespace AgenticAi\Ch04\ResearchLoop\Exception;

/**
 * A checkpoint file on disk is unreadable or does not carry the schema this
 * example writes. A corrupt checkpoint is a loud failure, never a silent
 * "start over" — resuming from half a session would be worse than stopping.
 */
final class MalformedCheckpointException extends \RuntimeException implements ResearchLoopError
{
}
