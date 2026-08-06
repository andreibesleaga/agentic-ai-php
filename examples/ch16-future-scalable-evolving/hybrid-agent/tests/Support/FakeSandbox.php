<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch16\HybridAgent\Support;

use AgenticAi\Ch16\HybridAgent\AgentSandbox;
use AgenticAi\Ch16\HybridAgent\SandboxExecResult;

/** Records every command and returns a canned result. */
final class FakeSandbox implements AgentSandbox
{
    /** @var list<string> */
    public array $calls = [];

    private readonly SandboxExecResult $result;

    public function __construct(?SandboxExecResult $result = null)
    {
        $this->result = $result ?? new SandboxExecResult('ok', '', 0);
    }

    /** Canned stdout, spelled here so a test need not import the result type. */
    public static function returning(string $stdout, int $exitCode = 0): self
    {
        return new self(new SandboxExecResult($stdout, '', $exitCode));
    }

    public function exec(string $command): SandboxExecResult
    {
        $this->calls[] = $command;

        return $this->result;
    }
}
