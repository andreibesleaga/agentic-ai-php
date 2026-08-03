<?php

declare(strict_types=1);

namespace AgenticAi\Ch07\ValidationReasoningLoop;

/**
 * A tool refused or blew up mid-plan. {@see MockTools} raises it for the
 * deliberately-broken `boom` tool and for an unknown tool name.
 *
 * The loop catches it (and anything else a dispatcher throws), writes a
 * reflection into the Chapter 6 buffer, and returns a failed result with
 * whatever steps had already succeeded.
 */
final class ToolFailureException extends \RuntimeException implements ValidationReasoningLoopException
{
}
