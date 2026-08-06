<?php

declare(strict_types=1);

namespace AgenticAi\Ch13\PersonalAgent\Exception;

/**
 * The filesystem server refused a call — most often the sandbox rejecting a
 * path, sometimes a missing file. Raised on the *client* side, from the
 * `isError: true` result the server sent back, so the orchestrator handles a
 * refusal the same way whether it crossed a process boundary or not.
 */
final class FsToolException extends \RuntimeException implements PersonalAgentError
{
    public const string FALLBACK_MESSAGE = 'MCP filesystem error';
}
