# concierge-vendor

Chapter 11 — Agent-to-Agent (A2A) Protocol. PHP replica of
[`ch11-a2a-protocol/concierge-vendor`](https://github.com/andreibesleaga/agentic-ai-architectures/tree/main/examples/ch11-a2a-protocol) in the
[TypeScript original](https://github.com/andreibesleaga/agentic-ai-architectures).

## What it demonstrates

An A2A protocol pair built on the mandated [`andreibesleaga/a2a-php`](https://packagist.org/packages/andreibesleaga/a2a-php) SDK (A2A spec v0.3.0): agent-card discovery at `/.well-known/agent-card.json`, bearer-gated JSON-RPC 2.0 `message/send` and `message/stream` (SSE). The vendor composes the SDK's `A2AProtocol_v030` + `StreamingServer`/`SSEStreamer` behind a `php -S` router script, with a custom `InventoryAgentExecutor` publishing WORKING → artifact-update → COMPLETED on the SDK's `ExecutionEventBus`; the concierge uses `A2AClient` for discovery plus a bearer-aware wrapper over the SDK's `StreamingClient` for SSE consumption.

## Simplifications vs the TypeScript version

- The TS original hand-rolls the whole protocol on `node:http` with zero deps; this replica instead demonstrates a real community A2A SDK — the JSON-RPC engine, task lifecycle, models, and SSE mechanics come from `andreibesleaga/a2a-php`. Hand-written parts mirror what TS also hand-writes: the executor logic, bearer auth, and the offline LLM fallback.
- The SDK targets A2A spec **v0.3.0** (the TS README says v1.0); v0.3.0's wire shapes actually match the TS frames more closely than real v1.0 would. SSE `data:` payloads are full JSON-RPC envelopes (`{jsonrpc,id,result:{kind,...}}`), so the concierge unwraps `result` before matching on `kind`.
- One worker per connection under `php -S` — no ReactPHP or event loop; the SDK's `SSEStreamer` no-ops under the CLI SAPI, so stream tests run against a real `php -S` process.
- PHPUnit boots `php -S` via `proc_open` and polls the agent-card URL for readiness (no sleeps) before running the client and killing the server.

## Status

Scaffold only — no implementation yet. This README documents the intended
shape; see [`PYTHON-PHP-REPLICATION-PLAN.md`](../../../../PYTHON-PHP-REPLICATION-PLAN.md)
§6 for the full port specification.

## Run offline (pending implementation)

```bash
# from the repo root, once implemented:
php examples/ch11-a2a-protocol/concierge-vendor/src/main.php
```

No API keys required — the offline-deterministic fallback path runs by
default (see the root README's Conventions section).

## Run live (pending implementation)

```bash
cp examples/ch11-a2a-protocol/concierge-vendor/.env.example examples/ch11-a2a-protocol/concierge-vendor/.env
# fill in real keys, then:
php examples/ch11-a2a-protocol/concierge-vendor/src/main.php
```

## Test (pending implementation)

```bash
vendor/bin/phpunit --testsuite ch11
```

Live tests (tagged `@group live`) are excluded by default; run them
explicitly with `vendor/bin/phpunit --group live` once real keys are set in
a local `.env`.

## Environment variables

- `VENDOR_BEARER_TOKEN` — Bearer token the concierge presents to the vendor.
- `VENDOR_PORT` — Port the vendor server listens on.
- `OPENROUTER_API_KEY` — Optional — enables LLM-generated artifact text.
- `OPENROUTER_MODEL` — Optional model override.
