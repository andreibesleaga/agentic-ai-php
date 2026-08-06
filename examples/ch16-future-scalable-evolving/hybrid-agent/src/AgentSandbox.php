<?php

declare(strict_types=1);

namespace AgenticAi\Ch16\HybridAgent;

/**
 * Ch16 §16.7 — the sandbox seam.
 *
 * The manuscript calls `ctx.sandbox.shell.exec({ command })` against the
 * Kubernetes Agent Sandbox CRDs (SandboxClaim / SandboxTemplate /
 * SandboxWarmPool). What the orchestrator actually needs is this one method,
 * and nothing more — which is the point of §16.7: swapping a laptop-local
 * executor for a pod-per-execution one is a constructor change, because the
 * loop above only ever sees this interface.
 *
 * This port ships only {@see LocalSandbox}. The Kubernetes implementation is out
 * of scope here, in the Python port, and in this repository generally — see the
 * README.
 */
interface AgentSandbox
{
    /**
     * Run one command and return the outcome.
     *
     * Implementations must not throw for a failing command: a non-zero exit is
     * a {@see SandboxExecResult}, so the model can read it and self-correct.
     */
    public function exec(string $command): SandboxExecResult;
}
