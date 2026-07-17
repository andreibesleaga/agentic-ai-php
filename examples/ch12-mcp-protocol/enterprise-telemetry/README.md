# enterprise-telemetry

Chapter 12 — The Model Context Protocol. PHP replica of
[`ch12-mcp-protocol/enterprise-telemetry`](https://github.com/andreibesleaga/agentic-ai-architectures/tree/main/examples/ch12-mcp-protocol) in the
[TypeScript original](https://github.com/andreibesleaga/agentic-ai-architectures).

## What it demonstrates

The canonical MCP port: one tool, `fetch_customer_telemetry` (`customerId: string >= 5`, `includeBilling?: bool`), returning a text summary plus a JSON dump, with in-band errors via `isError`. Mandated PHP approach: the **official PHP MCP SDK** ([`mcp/sdk`](https://github.com/modelcontextprotocol/php-sdk), Symfony/PHP Foundation/Anthropic collaboration) — an `#[McpTool]` method with attribute-level schema validation (`#[Schema(minLength: 5)]`), `StdioTransport` server, the SDK's official `Client` spawning `php src/server.php`, and `ToolCallException` for the in-band `isError` path; diagnostics to STDERR only.

## Simplifications vs the TypeScript version

- A fixed timestamp via a `TELEMETRY_FAKE_NOW` env var replaces `new Date().toISOString()` for deterministic output.
- `mcp/sdk` is pre-1.0 with breaking renames between releases — the version is pinned exact (0.7.0) and the API re-verified against the installed package immediately before implementation (documented risk in the master plan §5b M4).

## Status

Scaffold only — no implementation yet. This README documents the intended
shape; see [`PYTHON-PHP-REPLICATION-PLAN.md`](../../../../PYTHON-PHP-REPLICATION-PLAN.md)
§6 for the full port specification.

## Run offline (pending implementation)

```bash
# from the repo root, once implemented:
php examples/ch12-mcp-protocol/enterprise-telemetry/src/main.php
```

No API keys required — the offline-deterministic fallback path runs by
default (see the root README's Conventions section).

## Run live (pending implementation)

```bash
cp examples/ch12-mcp-protocol/enterprise-telemetry/.env.example examples/ch12-mcp-protocol/enterprise-telemetry/.env
# fill in real keys, then:
php examples/ch12-mcp-protocol/enterprise-telemetry/src/main.php
```

## Test (pending implementation)

```bash
vendor/bin/phpunit --testsuite ch12
```

Live tests (tagged `@group live`) are excluded by default; run them
explicitly with `vendor/bin/phpunit --group live` once real keys are set in
a local `.env`.

## Environment variables

- `OPENROUTER_API_KEY` — Optional — enables LLM-generated telemetry summary text.
- `OPENROUTER_MODEL` — Optional model override.
- `TELEMETRY_FAKE_NOW` — Optional — fixed ISO timestamp for deterministic test output.
