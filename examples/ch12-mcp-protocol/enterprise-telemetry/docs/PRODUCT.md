# enterprise-telemetry (PHP, Chapter 12 §12.9 — The Model Context Protocol) — Product Design

> Companion document for **Chapter 12 §12.9** of *Agentic AI Architectures: Multi-Agent System Patterns with TypeScript*, PHP port. Ported from the TypeScript original's [`docs/PRODUCT.md`](https://github.com/andreibesleaga/agentic-ai-architectures/tree/main/examples/ch12-mcp-protocol/enterprise-telemetry/docs/PRODUCT.md).

## 1. Summary

A minimal **MCP server** that exposes one capability — `fetch_customer_telemetry` — and the
**client that launches it over stdio**. Together they are the smallest complete demonstration of
what MCP buys you: a tool written here, in PHP, is callable by a host written in anything, because
the only thing the two sides share is a JSON-RPC contract that the tool's own signature generates.

The teaching point is *how little you write*. The tool is one method with two attributes. The
schema, its publication in `tools/list`, and the validation of every incoming call are all derived
from that method — the same declaration, used three ways.

## 2. PRD — Product Requirements

- **Audience.** A reader of Chapter 12 who has seen the protocol described and wants to watch two
  processes actually negotiate it; a PHP developer who needs a template for exposing an internal
  system to an agent host.
- **Problem.** Every host—tool integration used to be bespoke: a custom function-calling shim per
  model, per framework, per orchestrator. MCP replaces N×M adapters with one protocol, but only if
  a server is cheap enough to write that people write them.
- **Goals.** (a) one tool, fully typed, with its schema derived rather than hand-written;
  (b) failures visible to the model in-band rather than as transport crashes; (c) STDOUT reserved
  for JSON-RPC, absolutely; (d) a client that proves the server works without installing a host;
  (e) every one of the above assertable offline, keyless and deterministically.
- **Non-goals.** Authentication, sessions, resources, prompts, sampling, progress notifications,
  pagination, a real database, or a remote transport. Chapter 16 takes the same SDK to Streamable
  HTTP; this example stays on stdio so the process boundary is the only moving part.
- **Acceptance criteria (Table 12-4).** (a) the tool is registered with a validated input schema;
  (b) invalid input and tool failures are reported rather than thrown; (c) diagnostics never
  contaminate the JSON-RPC stream; (d) strict types and the current official SDK.

## 3. SPEC — Functional & Non-Functional

**Functional**

- `src/TelemetryCapabilities.php` — the `#[McpTool]` method. `#[Schema(minLength: 5)] string $customerId`,
  `bool $includeBilling = false`; returns two `TextContent` parts (summary, JSON dump) inside a
  `CallToolResult`; throws `ToolCallException` — and only that type — for the in-band error path.
- `src/TelemetryServerFactory.php` — `Server::builder()`: server identity, `§12.9` instructions
  string, a PSR-11 container holding the pre-built capability, and attribute discovery over `src/`.
- `src/server.php` — the stdio bootstrap a host launches. Writes its one readiness line to STDERR.
- `src/TelemetryDemo.php` + `src/client.php` — the demo client: `Client::builder()`, a stdio
  transport spawning `PHP_BINARY src/server.php` with an explicit environment allowlist,
  `listTools()`, `callTool()`, and printing.
- `src/TelemetryBackend.php`, `TelemetryFacts.php`, `Billing.php` — the mock backend and the record
  it produces. The field names and their order are a **cross-language wire contract**.
- `src/Clock.php` / `EnvClock.php` — the only clock reading, honouring `TELEMETRY_FAKE_NOW`.
- `src/TelemetrySummarizer.php` + `TemplateSummarizer.php` + `OpenRouterSummarizer.php` +
  `SummarizerFactory.php` — the three-armed LLM seam.
- `src/Diagnostics.php` — the STDERR discipline as an injectable object.
- `bin/main.php` — the repo-standard entry point.

**Non-functional**

- PHP 8.3+; `mcp/sdk` pinned to exactly **0.10.0** (pre-1.0, breaking renames between releases) and
  `openai-php/client` for the optional live arm.
- PHPStan level 9, PHPMD complexity ruleset, PSR-12 — all clean.
- Determinism: no wall clock outside `EnvClock`, no randomness, no sleeps, no fixed ports. The
  `initialize` handshake is the readiness signal.
- Keyless-green: the whole suite and both entry points run and pass with every provider key unset.
- **The JSON dump is a cross-language contract.** Two-space indent, TypeScript field order,
  `billing` omitted entirely when not requested — byte-identical to the TypeScript and Python
  servers' second content part, and asserted rather than assumed.

**Out-of-scope**

- Any authorisation decision, any persistence, any remote transport, any second tool.

## 4. User Stories

1. *As a reader of Chapter 12, I want to see a host and a server negotiate capabilities for real, so
   that `initialize` stops being a box in a diagram.*
   - Given `php bin/main.php`, when the client connects, then it prints the tool the server
     advertised, including the schema the server derived from a PHP method signature.

2. *As a tool author, I want the input schema to come from the code, not from a second copy of the
   truth.*
   - Given `#[Schema(minLength: 5)] string $customerId`, when a host reads `tools/list`, then it
     sees `{"type":"string","minLength":5}` and `required: ["customerId"]` — and a call with
     `"x"` is rejected before the handler runs.

3. *As an agent author, I want a tool failure to reach the model as text it can act on, not as a
   dead session.*
   - Given a backend that throws, when the tool is called, then the host receives
     `isError: true` with `Error: …` in the content, and the connection stays open.

4. *As an operator, I want to be sure a debug line can never corrupt the protocol.*
   - Given the server logs `[telemetry] fetch start …` on every call, when the client parses the
     stream, then every byte on STDOUT was a JSON-RPC frame and the diagnostic arrived on STDERR.

5. *As a CI maintainer, I want the same result on a laptop with a populated `.env` as on a clean
   runner.*
   - Given a developer shell full of provider keys, when the tests spawn the server, then the child
     receives an explicit allowlist that contains none of them, and the offline assertions hold.

## 5. Architecture

```
        ┌──────────────────┐   stdio JSON-RPC   ┌──────────────────────────┐
        │  MCP host        │ ─────────────────▶ │  src/server.php          │
        │  (Claude Desktop │                    │  Mcp\Server\Server       │
        │   / Cursor /     │ ◀───────────────── │  + StdioTransport        │
        │   src/client.php)│   content parts    │                          │
        └──────────────────┘                    └───────────┬──────────────┘
                                                            │ discovery + container
                                                            ▼
                                              ┌───────────────────────────┐
                                              │ TelemetryCapabilities     │
                                              │  #[McpTool]               │
                                              │  #[Schema(minLength: 5)]  │
                                              └──┬─────────┬──────────┬───┘
                                                 │         │          │
                                    TelemetryBackend  Summarizer   Diagnostics
                                    (Clock → fixed    (template |   (STDERR only)
                                     record)           OpenRouter)
```

See [`context.png`](./context.png) for the system-context view, copied unchanged from the TypeScript
original because it names no language. The original's `components.png` and `runtime.png` are not
carried over: both name TypeScript identifiers, and `runtime.png` draws the invalid-argument branch
as an in-band `isError`, which is precisely where `mcp/sdk` behaves differently (see the README's
*Simplifications*).

**Dependencies point one way.** `TelemetryCapabilities` knows the backend, the summariser interface
and the diagnostics sink — nothing else. It does not know the transport, the server, the container
or the environment. That is why the same object graph is driven by a real subprocess in `tests/E2E`
and by hand-written JSON-RPC frames in `tests/Integration`, with no test doubles for the SDK itself.

## 6. Risks

- **`mcp/sdk` is pre-1.0.** 0.7.0 renames APIs relative to 0.6.x, 0.10.0 moves every class into the
  `Mcp\Schema`, `Mcp\Client` and `Mcp\Server` namespaces, and later releases will rename more. The version
  is pinned exactly, and every SDK class this example touches is listed in the README table so a
  future upgrade has a checklist rather than a search.
- **The default protocol version moves.** 0.10.0 settles on `2025-11-25`, the newest revision of the `initialize` handshake; its client offers
  `2026-07-28` first and falls back. A host pinned to an older
  version negotiates down; a newer spec revision will need the pin re-checked.
- **`InMemoryTransport` does not return responses.** The SDK's in-memory server transport processes
  messages and then drops every queued reply, because it never drains the session's outgoing queue
  the way `StdioTransport` does on each loop pass. `tests/Support/FrameRecorder.php` extends it and
  drains explicitly; anyone reusing it for ch13 or ch16 needs that override too.
