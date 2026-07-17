# personal-agent

Chapter 13 — OS-Level Personal Agents. PHP replica of
[`ch13-advanced-agentic/personal-agent`](https://github.com/andreibesleaga/agentic-ai-architectures/tree/main/examples/ch13-advanced-agentic) in the
[TypeScript original](https://github.com/andreibesleaga/agentic-ai-architectures).

## What it demonstrates

A local multi-modal agent with its own minimal filesystem MCP server (no dependency on the npm reference server), vendored `AnthropicClient` with base64 image blocks, plus port-budget tracking, pairing, and telemetry. Mandated PHP approach: the fs MCP server is built on the **official PHP MCP SDK** ([`mcp/sdk`](https://github.com/modelcontextprotocol/php-sdk)) — an `FsCapabilities` class with read/list/write `#[McpTool]` methods doing `realpath()` containment checks against `AGENT_HOME` (throwing `ToolCallException` on escape attempts), served over `StdioTransport`; the SDK's official `Client` spawns it.

## Simplifications vs the TypeScript version

- **CLI channel only** — the Telegram channel (`grammY` in TypeScript) is dropped entirely for this replica; there is no PHP Telegram adapter.
- Budget tracker and pairing logic are otherwise direct ports.

## Status

Scaffold only — no implementation yet. This README documents the intended
shape; see [`PYTHON-PHP-REPLICATION-PLAN.md`](../../../../PYTHON-PHP-REPLICATION-PLAN.md)
§6 for the full port specification.

## Run offline (pending implementation)

```bash
# from the repo root, once implemented:
php examples/ch13-advanced-agentic/personal-agent/src/main.php
```

No API keys required — the offline-deterministic fallback path runs by
default (see the root README's Conventions section).

## Run live (pending implementation)

```bash
cp examples/ch13-advanced-agentic/personal-agent/.env.example examples/ch13-advanced-agentic/personal-agent/.env
# fill in real keys, then:
php examples/ch13-advanced-agentic/personal-agent/src/main.php
```

## Test (pending implementation)

```bash
vendor/bin/phpunit --testsuite ch13
```

Live tests (tagged `@group live`) are excluded by default; run them
explicitly with `vendor/bin/phpunit --group live` once real keys are set in
a local `.env`.

## Environment variables

- `AGENT_HOME` — The only directory the fs MCP server is allowed to read/write.
- `ANTHROPIC_API_KEY` — Optional — unset falls back to a deterministic scripted trace.
- `ANTHROPIC_MODEL` — Optional model override.
- `BUDGET_MAX_TOKENS` — Per-run token budget.
- `BUDGET_MAX_ITERATIONS` — Per-run iteration cap.
- `BUDGET_MAX_WALLCLOCK_MS` — Per-run wall-clock cap in milliseconds.
