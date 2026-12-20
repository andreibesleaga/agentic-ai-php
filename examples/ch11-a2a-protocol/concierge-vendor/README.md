# concierge-vendor

Chapter 11 — Agent2Agent (A2A) Protocol. PHP replica of
[`ch11-a2a-protocol/concierge-vendor`](https://github.com/andreibesleaga/agentic-ai-architectures/tree/main/examples/ch11-a2a-protocol) in the
[TypeScript original](https://github.com/andreibesleaga/agentic-ai-architectures).

## What it demonstrates

An A2A protocol pair built on the mandated [`andreibesleaga/a2a-php`](https://packagist.org/packages/andreibesleaga/a2a-php) SDK (A2A spec v0.3.0): agent-card discovery at `/.well-known/agent-card.json`, bearer-gated JSON-RPC 2.0 `message/send` and `message/stream` (SSE). The vendor composes the SDK's `A2AProtocol_v030` + `StreamingServer`/`SSEStreamer` behind a `php -S` router script, with a custom `InventoryAgentExecutor` publishing WORKING → artifact-update → COMPLETED on the SDK's `ExecutionEventBus`; the concierge uses `A2AClient` for discovery plus a bearer-aware wrapper over the SDK's `StreamingClient` for SSE consumption.

## Simplifications vs the TypeScript version

- The TS original hand-rolls the whole protocol on `node:http` with zero deps; this replica instead demonstrates a real community A2A SDK — the JSON-RPC engine, task lifecycle, models, and SSE mechanics come from `andreibesleaga/a2a-php`. Hand-written parts mirror what TS also hand-writes: the executor logic, bearer auth, and the offline LLM fallback.
- The SDK targets A2A spec **v0.3.0** (the TS README says v1.0); v0.3.0's wire shapes actually match the TS frames more closely than real v1.0 would. SSE `data:` payloads are full JSON-RPC envelopes (`{jsonrpc,id,result:{kind,...}}`), so the concierge unwraps `result` before matching on `kind`.
- One worker per connection under `php -S` — no ReactPHP or event loop; the SDK's `SSEStreamer` no-ops under the CLI SAPI, so stream tests run against a real `php -S` process.
- PHPUnit boots `php -S` via `proc_open` and polls the agent-card URL for readiness (no sleeps) before running the client and killing the server.

## Run offline

The default — no keys, no fixed port, nothing left listening:

```bash
php examples/ch11-a2a-protocol/concierge-vendor/bin/main.php
php examples/ch11-a2a-protocol/concierge-vendor/bin/main.php SKU-99
```

`bin/main.php` boots a Vendor on an OS-assigned port, runs the Concierge
against it, and shuts it down — one command for the whole A2A round trip.
The TypeScript original expects two terminals, and both halves are still here
if you want them:

```bash
# terminal 1 — the -d flag is not optional; a buffer in front of PHP holds
# every SSE frame until the response ends, and message/stream stops streaming
php -S 127.0.0.1:8080 -d output_buffering=0 examples/ch11-a2a-protocol/concierge-vendor/bin/vendor.php

# terminal 2
php examples/ch11-a2a-protocol/concierge-vendor/bin/concierge.php SKU-42
```

`VENDOR_BASE_URL` points the Concierge anywhere — including at the **TypeScript**
Vendor, which is how the cross-language wire check is run.

## Run live (env vars)

```bash
cp examples/ch11-a2a-protocol/concierge-vendor/.env.example examples/ch11-a2a-protocol/concierge-vendor/.env
$EDITOR examples/ch11-a2a-protocol/concierge-vendor/.env   # set OPENROUTER_API_KEY
php examples/ch11-a2a-protocol/concierge-vendor/bin/main.php
```

With a key set, the artifact text is model-written; without one — or if the
call fails — it is the same deterministic template, so the demo never crashes
and never leaks a provider error.

## Test

```bash
php vendor/bin/phpunit --testsuite ch11          # 69 tests, keyless, no network
./scripts/live.sh ch11                           # 2 live tests against OpenRouter
```

The suite is two-tier: in-process tests drive `VendorApp::handle()` array-in /
array-out, and the end-to-end tests spawn a real `php -S` through `proc_open` on
an **OS-assigned port**, poll the agent-card URL for readiness (never `sleep`),
assert the 401 path and the full `working → artifact-update → completed` SSE
sequence, then kill the server. The SDK's `SSEStreamer` no-ops under the CLI
SAPI, which is why streaming is only ever tested against a real server process.

Live tests carry `#[Group('live')]` and are excluded by default; they skip
cleanly when `OPENROUTER_API_KEY` is absent rather than failing.

## Environment variables

- `VENDOR_BEARER_TOKEN` — Bearer token the concierge presents to the vendor.
- `VENDOR_PORT` — Port the vendor server listens on.
- `OPENROUTER_API_KEY` — Optional — enables LLM-generated artifact text.
- `OPENROUTER_MODEL` — Optional model override.

A real deployment must tell users they are talking to an AI system (EU AI Act Article 50(1)); this example does not.
