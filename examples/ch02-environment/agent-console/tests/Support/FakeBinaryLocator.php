<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch02\AgentConsole\Support;

use AgenticAi\Ch02\AgentConsole\BinaryLocator;

/**
 * A `PATH` described as a lookup table. Nothing about the machine running the
 * suite can change what these tests see.
 */
final readonly class FakeBinaryLocator implements BinaryLocator
{
    /** @param array<string,string> $paths binary name => absolute path */
    public function __construct(private array $paths = [])
    {
    }

    public function locate(string $binary): ?string
    {
        return $this->paths[$binary] ?? null;
    }
}
