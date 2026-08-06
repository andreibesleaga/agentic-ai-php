<?php

declare(strict_types=1);

namespace AgenticAi\Ch16\HybridAgent;

/**
 * The outcome of one sandboxed command, as a value.
 *
 * A non-zero exit is data, not an exception: the orchestrator records it in the
 * trace and the model gets to see what went wrong on the next iteration.
 *
 * `$tokensUsed` is always 0 — running a command burns no LLM tokens — but the
 * orchestrator's budget meter sums the field over every step, so the contract
 * carries it exactly as the TypeScript `SandboxExecResult` does.
 */
final readonly class SandboxExecResult
{
    public function __construct(
        public string $stdout,
        public string $stderr,
        public int $exitCode,
        public int $tokensUsed = 0,
    ) {
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'stdout' => $this->stdout,
            'stderr' => $this->stderr,
            'exitCode' => $this->exitCode,
            'tokensUsed' => $this->tokensUsed,
        ];
    }
}
