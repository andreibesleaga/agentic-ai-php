<?php

declare(strict_types=1);

namespace AgenticAi\Ch16\HybridAgent;

/**
 * Ch16 §16.7 — what the orchestrator needs from an MCP client, and nothing more.
 *
 * The manuscript writes `ctx.mcp.callTool(tool, args)`; this keeps that surface
 * exactly. Everything else the protocol offers — resources, prompts, sampling —
 * is real and useful and irrelevant to this loop.
 */
interface McpToolCaller
{
    /**
     * Call one tool and return the result as plain JSON-able data.
     *
     * Implementations must not throw. A tool that fails answers in-band with
     * `isError: true`; a *transport* failure comes back as `{"error": "…"}`, so
     * an unreachable server shows up honestly in the trace instead of aborting a
     * run that has other steps to make.
     *
     * @param array<string, mixed> $args
     *
     * @return array<string, mixed>
     */
    public function callTool(string $name, array $args): array;
}
