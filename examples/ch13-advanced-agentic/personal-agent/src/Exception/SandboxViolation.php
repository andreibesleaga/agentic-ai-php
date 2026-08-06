<?php

declare(strict_types=1);

namespace AgenticAi\Ch13\PersonalAgent\Exception;

/**
 * A path left the workspace. The file is never opened, and the message names
 * the path the caller asked for — never the resolved one, which would leak the
 * host's directory layout back to whoever probed it.
 */
final class SandboxViolation extends \RuntimeException implements PersonalAgentError
{
    public const string PREFIX = 'Access denied: path outside allowed directory: ';

    public const string EMPTY_PATH = 'Access denied: an empty path names nothing inside the allowed directory.';

    public static function forPath(string $requested): self
    {
        return new self(self::PREFIX . $requested);
    }

    public static function forEmptyPath(): self
    {
        return new self(self::EMPTY_PATH);
    }
}
