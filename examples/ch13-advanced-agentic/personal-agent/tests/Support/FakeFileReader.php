<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch13\PersonalAgent\Support;

use AgenticAi\Ch13\PersonalAgent\Exception\FsToolException;
use AgenticAi\Ch13\PersonalAgent\FileReader;

/**
 * An in-memory stand-in for the MCP filesystem client.
 *
 * The orchestrator tests use it so they can assert *how many* reads happened —
 * "zero, for an unapproved sender" is an acceptance criterion, and a real
 * subprocess would make it slow to check and easy to get wrong. The real client
 * and the real sandbox are covered separately, over a real process boundary.
 */
final class FakeFileReader implements FileReader
{
    /** @var list<string> every path this reader was asked for, in order */
    public array $requested = [];

    /** @param array<string, string> $files path => contents; anything else is refused */
    public function __construct(private readonly array $files = [])
    {
    }

    public function readTextFile(string $path): string
    {
        $this->requested[] = $path;

        return $this->files[$path]
            ?? throw new FsToolException('Access denied: path outside allowed directory: ' . $path);
    }
}
