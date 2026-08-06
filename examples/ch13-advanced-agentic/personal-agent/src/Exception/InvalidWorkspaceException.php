<?php

declare(strict_types=1);

namespace AgenticAi\Ch13\PersonalAgent\Exception;

/**
 * `AGENT_HOME` does not name a directory. A misconfigured sandbox root is a
 * deployment mistake, not an attack, and it fails at boot rather than on the
 * first tool call — an agent with no enforceable boundary must not start.
 */
final class InvalidWorkspaceException extends \RuntimeException implements PersonalAgentError
{
    public static function notADirectory(string $path): self
    {
        return new self(sprintf('Workspace root is not a directory: %s', $path));
    }
}
