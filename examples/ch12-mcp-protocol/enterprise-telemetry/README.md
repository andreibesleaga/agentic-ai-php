# enterprise-telemetry

Chapter 12 — The Model Context Protocol. PHP replica of
[`ch12-mcp-protocol/enterprise-telemetry`](https://github.com/andreibesleaga/agentic-ai-architectures/tree/main/examples/ch12-mcp-protocol) in the
[TypeScript original](https://github.com/andreibesleaga/agentic-ai-architectures).

## What it demonstrates

The canonical MCP port: one tool, `fetch_customer_telemetry` (`customerId: string >= 5`, `includeBilling?: bool`), returning a text summary plus a JSON dump, with in-band errors via `isError`. Planned PHP approach: `logiscape/mcp-sdk-php` server and client over stdio (client spawns `php src/server.php`), manual min-length validation in the tool handler, diagnostics to STDERR only.

## Simplifications vs the TypeScript version

- A fixed timestamp via a `TELEMETRY_FAKE_NOW` env var replaces `new Date().toISOString()` for deterministic output.
- The `logiscape/mcp-sdk-php` API surface needs verifying against its current release before implementation; if it doesn't fit, the fallback is the plain JSON-RPC approach used in Chapter 16 (documented risk in the master plan).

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
