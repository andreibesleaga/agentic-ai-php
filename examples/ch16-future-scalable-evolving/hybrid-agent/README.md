# hybrid-agent

Chapter 16 — Future: Scalable, Self-Evolving. PHP replica of
[`ch16-future-scalable-evolving/hybrid-agent`](https://github.com/andreibesleaga/agentic-ai-architectures/tree/main/examples/ch16-future-scalable-evolving) in the
[TypeScript original](https://github.com/andreibesleaga/agentic-ai-architectures).

## What it demonstrates

An orchestrator/reflection/schemas/llm/config loop against OpenRouter, backed by an MCP server and a `LocalSandbox` for tool execution. Mandated PHP approach: the MCP server uses the **official PHP MCP SDK** ([`mcp/sdk`](https://github.com/modelcontextprotocol/php-sdk)) `StreamableHttpTransport` as a front controller under `php -S` — building the `Server` fresh per request reproduces the TS server's deliberate statelessness for free — with a `query_orders` `#[McpTool]` over PDO SQLite (seed logic ported from `seed.ts`); `LocalSandbox` via `proc_open` with a timeout; the client is the SDK's official HTTP client (no hand-rolled curl wrapper).

## Simplifications vs the TypeScript version

- The Kubernetes shim, `bin/kind`, and any `tests/e2e/k8s-*` equivalents are excluded — Tier-3 K8s e2e is out of scope for this replica, same as the Python port.
- The SDK's Streamable-HTTP transport is used in plain request/response mode — `query_orders` needs no server-push, so SSE notifications are not exercised (matching the TS example, which also never streams tokens).

## Status

Scaffold only — no implementation yet. This README documents the intended
shape; see [`PYTHON-PHP-REPLICATION-PLAN.md`](../../../../PYTHON-PHP-REPLICATION-PLAN.md)
§6 for the full port specification.

## Run offline (pending implementation)

```bash
# from the repo root, once implemented:
php examples/ch16-future-scalable-evolving/hybrid-agent/src/main.php
```

No API keys required — the offline-deterministic fallback path runs by
default (see the root README's Conventions section).

## Run live (pending implementation)

```bash
cp examples/ch16-future-scalable-evolving/hybrid-agent/.env.example examples/ch16-future-scalable-evolving/hybrid-agent/.env
# fill in real keys, then:
php examples/ch16-future-scalable-evolving/hybrid-agent/src/main.php
```

## Test (pending implementation)

```bash
vendor/bin/phpunit --testsuite ch16
```

Live tests (tagged `@group live`) are excluded by default; run them
explicitly with `vendor/bin/phpunit --group live` once real keys are set in
a local `.env`.

## Environment variables

- `OPENROUTER_API_KEY` — Required for live runs (https://openrouter.ai/keys).
- `OPENROUTER_MODEL` — Optional model override.
- `MCP_ENDPOINT` — Optional — where the MCP server lives.
- `TOKEN_BUDGET` — Optional — hard token budget for the orchestrator loop.
- `MAX_ITER` — Optional — max orchestrator iterations.
