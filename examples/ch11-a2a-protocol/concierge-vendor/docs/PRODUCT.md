# concierge-vendor (PHP, Chapter 11 — The Agent-to-Agent Protocol) — Product Design

PHP replica of the TypeScript original. This document is the design record; the
[README](../README.md) is the operating manual.

## 1. Summary

Two agents that share nothing but a contract. A **Concierge** needs stock information it does not
have; a **Vendor** has it. Neither imports the other, and in the cross-language check they are not
even written in the same language — the Concierge discovers the Vendor by fetching its **agent card**,
authenticates with a bearer token, and consumes a **streamed task** over JSON-RPC 2.0 and
Server-Sent Events.

That is the whole lesson of the chapter: once agents talk over a published protocol rather than a
function call, they can be replaced, relocated or rewritten independently. Everything else here —
the inventory numbers, the summary sentence — is scaffolding for that one idea.

## 2. PRD — Product Requirements

**Goal.** Demonstrate a faithful A2A exchange that a reader can run in one command and inspect frame
by frame.

**Must have**
- Agent-card discovery at `GET /.well-known/agent-card.json`.
- `POST /a2a` speaking JSON-RPC 2.0, gated by a bearer token, supporting `message/send` (a single
  JSON reply) and `message/stream` (SSE).
- The streamed task emits, in order: a `working` status update, an artifact update carrying the
  report, and a `completed` status update.
- An unauthenticated request is rejected with 401 before any work happens.
- Runs end to end with **no API keys** and no fixed port.

**Must not**
- Require two terminals to see it work (the TypeScript original does; `bin/main.php` fixes that).
- Leave a server listening after the demo or a test run.
- Crash or leak a provider error when a live call fails.

**Out of scope.** Task cancellation, push notifications, multi-turn conversations, and persistence —
all real parts of A2A, none of them what Chapter 11 is teaching.

## 3. SPEC — Functional & Non-Functional

**Functional**
- `VendorApp::handle(array): array` — the protocol core as a pure function of a decoded request. This
  signature is the design decision that matters most: it makes the protocol testable without opening
  a socket, and leaves the router responsible only for transport.
- `InventoryAgentExecutor` — publishes the three lifecycle events on the SDK's `ExecutionEventBus`.
- `BearerAuth` — constant-time comparison; the SDK provides no request-level auth for send/stream.
- `ConciergeClient` — discovery, then either `message/send` or `message/stream`.
- `SseFramer` / `StreamEventCollector` — split on `\n\n`, unwrap the JSON-RPC envelope, match `kind`.
- `Llm` — the three-armed seam: no key → deterministic template; key → model text; key + throw → the
  *same* deterministic template.

**Non-functional**
- `declare(strict_types=1)` everywhere; PHPStan level 9; PHPMD complexity limits; PSR-12.
- No network in the default test run. Live tests carry `#[Group('live')]` and skip when the key is
  absent.
- Determinism: ephemeral ports, readiness polling, never `sleep()`. The task UUID and the port are
  the only values that legitimately vary between runs, and the cross-language diff normalises both.
- `php -S` must be started with `-d output_buffering=0`. This is not a tuning preference: with a
  buffer in front of it, PHP holds every SSE frame until the response ends, and `message/stream`
  silently stops being a stream while still passing a naive test.

## 4. User Stories

- *As a reader*, I run one command and watch a complete A2A round trip, so the protocol stops being
  abstract.
- *As a reader*, I run the PHP Concierge against the **TypeScript** Vendor and it just works, so I
  believe the interoperability claim instead of taking it on faith.
- *As a maintainer*, I assert on protocol frames in-process, so the fast tests do not depend on a
  socket — and I keep one real-process test, so the parts that only exist at the transport boundary
  are still covered.
- *As an operator*, I run the demo with no keys and no configuration and it exits 0.

## 5. Architecture

```
bin/main.php ──boots──> VendorProcess ──php -S──> bin/vendor.php  (router: routing, bearer, card)
     │                                                   │
     │                                            VendorApp  (a2a-php: A2AProtocol_v030)
     │                                                   │
     │                                        InventoryAgentExecutor ──> ExecutionEventBus
     │                                                   │                      │
     └──runs──> ConciergeClient ──JSON-RPC/SSE──────────┘                     Llm (3-arm seam)
                     │
              BearerStreamingClient ──> SseFramer ──> StreamEventCollector
```

The SDK owns the JSON-RPC engine, the task lifecycle, the models and the SSE mechanics. This example
owns exactly what the TypeScript original also hand-writes: the executor, the bearer gate, the agent
card and the LLM fallback. Where the two ports differ is *which* of those the framework supplies —
the boundary moved, the responsibilities did not.

## 6. Risks

- **`andreibesleaga/a2a-php` is 0.9.x beta** — pinned, and the API was verified against the installed
  source rather than its docs.
- **Spec version.** The SDK implements A2A **v0.3.0** while the chapter prose says v1.0. v0.3.0's
  wire shapes happen to match the TypeScript example's frames more closely than real v1.0 would; the
  README states this plainly rather than hiding it.
- **`SSEStreamer` is a no-op under the CLI SAPI**, so streaming can only be tested against a real
  server process. A suite that only exercised `VendorApp::handle()` would be green while the actual
  stream was broken — which is precisely why the process-boundary test is not optional here.
- **One worker per connection** under `php -S`. Fine for a demo, wrong for production; the README
  says so rather than implying otherwise.
