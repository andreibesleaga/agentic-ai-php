<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch16\HybridAgent\Support;

use AgenticAi\Ch16\HybridAgent\McpToolCaller;

/** Records every tool call and returns a canned payload. */
final class FakeMcpClient implements McpToolCaller
{
    /** @var list<array{name: string, args: array<string, mixed>}> */
    public array $calls = [];

    /** @var array<string, mixed> */
    private readonly array $result;

    /** @param array<string, mixed>|null $result */
    public function __construct(?array $result = null)
    {
        $this->result = $result ?? ['rows' => []];
    }

    public function callTool(string $name, array $args): array
    {
        $this->calls[] = ['name' => $name, 'args' => $args];

        return $this->result;
    }
}
