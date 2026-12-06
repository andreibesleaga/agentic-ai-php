# enterprise-telemetry (Chapter 12 §12.9 — The Model Context Protocol)

PHP port of the TypeScript original at
[`agentic-ai-architectures/examples/ch12-mcp-protocol/enterprise-telemetry`](https://github.com/andreibesleaga/agentic-ai-architectures/tree/main/examples/ch12-mcp-protocol/enterprise-telemetry).

A minimal **MCP server** exposing one tool, plus the **client that spawns it over stdio** — the
smallest complete demonstration that a capability written in one language and a host written in
another need to agree on nothing but a protocol.

## Product design

See [`docs/PRODUCT.md`](./docs/PRODUCT.md) for the unified PRD / SPEC / user stories / architecture,
and [`../THEORY.md`](../THEORY.md) for the chapter idea and the three-language comparison.

## What it demonstrates

One tool, `fetch_customer_telemetry`:

| Contract | Value |
| -------- | ----- |
| Parameters | `customerId: string` (`minLength: 5`), `includeBilling?: boolean` |
| Result | two text parts — a one-sentence summary, then the JSON payload |
| Failures | in-band as `isError: true`, so the model can read them and self-correct |
| Transport | stdio; STDOUT is JSON-RPC only, diagnostics go to STDERR |

Everything is built on the **official PHP MCP SDK**
([`mcp/sdk`](https://github.com/modelcontextprotocol/php-sdk) — a collaboration between the Symfony
team, the PHP Foundation and the MCP maintainers), pinned to **0.10.0**:

| Concern | `mcp/sdk` API used here |
| ------- | ----------------------- |
| Tool declaration | `#[McpTool(name:, description:)]` on a plain PHP method |
| Input schema | `#[Schema(minLength: 5)]` on the parameter — no hand-rolled validation |
| Registration | `Server::builder()->setDiscovery(__DIR__, ['.'])` scans this directory for the attribute |
| Handler instance | `Mcp\Server\Capability\Registry\Container::set()` + `setContainer()` — the capability keeps its constructor dependencies |
| Server transport | `Mcp\Server\Transport\StdioTransport` |
| In-band error | `throw new Mcp\Server\Exception\ToolCallException(...)` — the *only* exception type the SDK converts to `isError` |
| Client | `Mcp\Client\Client::builder()`, `connect(new Mcp\Client\Transport\StdioTransport(command: PHP_BINARY, args: [...]))`, `listTools()`, `callTool()`, `$result->isError` |

**The PHP signature is the contract.** The SDK reflects `fetchCustomerTelemetry()`, folds the
parameter types and the `#[Schema]` attribute into a JSON Schema, publishes that schema in
`tools/list`, and validates every incoming `tools/call` against it before the body runs. That is the
PHP counterpart of the manuscript's ZodRawShape (§12.9.4): one declaration, used both for validation
and for the schema the host shows the model.

## Module layout

```
src/
├── TelemetryCapabilities.php   # the #[McpTool] method — the whole tool contract
├── TelemetryServerFactory.php  # Server::builder() wiring: identity, discovery, container
├── server.php                  # ~10 LOC stdio bootstrap (what a host launches)
├── TelemetryDemo.php           # the client: spawn recipe, env allowlist, printing
├── client.php                  # the demo script — mirrors the TypeScript src/client.ts
├── TelemetryBackend.php        # mock backend: the fixed Enterprise/142/9800-USD record
├── TelemetryFacts.php          # the record + its JSON dump (a cross-language wire contract)
├── Billing.php                 # the optional billing block
├── Clock.php / EnvClock.php    # the one impure reading, behind TELEMETRY_FAKE_NOW
├── TelemetrySummarizer.php     # the LLM seam (interface)
├── TemplateSummarizer.php      #   ... arm 1: deterministic, offline
├── OpenRouterSummarizer.php    #   ... arms 2+3: live via openai-php/client, degrading on any throw
├── SummarizerFactory.php       # the only class that reads the provider environment
└── Diagnostics.php             # "STDERR, never STDOUT", as an injectable object
bin/
└── main.php                    # repo-standard entry point; delegates to src/client.php
tests/
├── Support/                    # fixed clock, failing summariser, in-process frame recorder
├── Unit/                       # the record, the backend, the clock, the tool body
├── Integration/                # JSON-RPC round trips in-process + the live LLM arm via ClientFake
└── E2E/                        # a real `proc_open` server subprocess, and bin/main.php as a process
```

## Run offline

```bash
# from the repo root
php examples/ch12-mcp-protocol/enterprise-telemetry/bin/main.php
php examples/ch12-mcp-protocol/enterprise-telemetry/bin/main.php CUST-99999
```

Exits `0` with no API key set. The client spawns `src/server.php`, negotiates capabilities, lists
the tools and calls one:

```
Discovered tools:
  • fetch_customer_telemetry — Retrieve real-time telemetry and (optionally) billing for a Customer ID.
    inputSchema: {"type":"object","properties":{"customerId":{"type":"string","minLength":5},"includeBilling":{"type":"boolean","default":false}},"required":["customerId"]}

Calling fetch_customer_telemetry({ customerId: "CUST-12345", includeBilling: true })…

isError: false
---
Customer CUST-12345 is on the Enterprise plan with 142 active seats.
---
{
  "customerId": "CUST-12345",
  "plan": "Enterprise",
  "activeSeats": 142,
  "lastSeenAt": "2026-01-15T09:30:00Z",
  "billing": {
    "mrr": 9800,
    "currency": "USD"
  }
}
```

(`lastSeenAt` is a real timestamp unless you set `TELEMETRY_FAKE_NOW`, as the transcript above does.)

To run **just the server**, for a real host such as Claude Desktop or Cursor:

```bash
php examples/ch12-mcp-protocol/enterprise-telemetry/src/server.php
```

## Run live (env vars)

```bash
cp examples/ch12-mcp-protocol/enterprise-telemetry/.env.example \
   examples/ch12-mcp-protocol/enterprise-telemetry/.env   # then fill in a key
OPENROUTER_API_KEY=sk-or-… php examples/ch12-mcp-protocol/enterprise-telemetry/bin/main.php
```

With a key set, the first content part is a one-sentence summary written by
`~anthropic/claude-haiku-latest` (override with `OPENROUTER_MODEL`). Everything else is unchanged, and
any provider failure degrades silently to the offline template — see
[`.env.example`](./.env.example).

## Test

```bash
# from the repo root
php vendor/bin/phpunit --testsuite ch12
```

38 tests, keyless, offline, deterministic — about four seconds, nearly all of it process spawning.
The tiering follows the TypeScript suite's layering rather than flattering it:

| Tier | What runs | What it costs |
| ---- | --------- | ------------- |
| **Unit/** | the record, the mock backend, the clock, the tool body — no protocol at all | microseconds |
| **Integration/** | a real `Server`, real attribute discovery, real schema validation, real JSON-RPC frames, but no subprocess (`tests/Support/FrameRecorder.php`); plus the live LLM arm through `openai-php`'s `ClientFake` | milliseconds |
| **E2E/** | the official SDK client really `proc_open`s `src/server.php`; and `bin/main.php` as a process (two deep, since the demo spawns the server itself) | ~3 s |

No sleeps and no ports anywhere: the `initialize` handshake **is** the readiness signal, and
`disconnect()` terminates the child on the failure path too. The e2e child receives an explicit
environment allowlist plus `TELEMETRY_FAKE_NOW`, so it can neither see a key from your shell nor
read a wall clock — the offline invariant is structural, not shell-hygiene-dependent.

Live tests carry `#[Group('live')]` and are excluded by default:

```bash
OPENROUTER_API_KEY=sk-or-… php vendor/bin/phpunit --group live --testsuite ch12
```

### Acceptance criteria (Table 12-4)

| # | Criterion | How it's verified |
| - | --------- | ----------------- |
| (a) | Tool registered with a validated input schema | `McpProtocolTest::a_…`: `tools/list` really advertises `minLength: 5` and `required: ["customerId"]`, derived from the PHP signature |
| (b) | Failures returned in-band, never thrown | `McpProtocolTest::b_a_failing_collaborator_…`: `isError: true` with the `Error: …` text. (Schema violations differ — see below.) |
| (b) | Happy path returns structured content | `McpProtocolTest::b_the_happy_path_…` and `StdioSpawnTest::it_calls_the_tool_…`: both content parts, exact payload |
| (c) | STDOUT is JSON-RPC only | `McpProtocolTest::c_…` (every emitted byte decodes as a frame) + `StdioSpawnTest::the_servers_diagnostics_…` (the diagnostics really came off the child's stderr) |
| (d) | Strict types + current official SDK | PHPStan level 9 across `src/`, and `mcp/sdk` pinned to 0.10.0 in the root `composer.json` |

## Simplifications vs the TypeScript version

- **A schema violation comes back as a JSON-RPC error, not as `isError: true`.** This is the one
  behavioural difference from the TypeScript original, and it is the SDK's choice, not the port's:
  `mcp/sdk`'s `CallToolHandler` validates arguments against the published schema *before* dispatch
  and answers a violation with `Error::forInvalidParams` (`-32602`), so the client's `callTool()`
  throws `RequestException`. `@modelcontextprotocol/sdk` and Python's FastMCP both fold that case
  into `isError`. Both readings are defensible under the spec — the MCP spec reserves in-band
  `isError` for errors *originating in the tool*, and a malformed argument arguably never reaches
  the tool. The in-band path is still exercised, and still reached exactly as the TypeScript reaches
  it: a collaborator throws, and the handler converts it (`tests/Integration/McpProtocolTest.php`).
  If you are porting a host, this is the line to read twice.
- **The clock is injected, and `TELEMETRY_FAKE_NOW` pins it.** The TypeScript calls
  `new Date().toISOString()` inline inside the mock backend. The house determinism rule forbids a
  bare clock in logic, and the Python port already solved it with this exact environment variable —
  so all three versions are made reproducible the same way.
- **The handler returns a `CallToolResult`, not a bare array.** `mcp/sdk` mirrors any non-
  `CallToolResult` return value into `structuredContent` as well as `content`; the TypeScript
  original emits `content` only. Python suppresses the same duplication with
  `structured_output=False`. Returning the result object is the PHP equivalent.
- **The demo client spawns with an explicit environment allowlist.** `@modelcontextprotocol/sdk`
  ships `getDefaultEnvironment()`; `mcp/sdk` passes whatever array you hand `proc_open`, or inherits
  everything when you hand it `null`. `TelemetryDemo::childEnvironment()` is this port's equivalent
  of the TypeScript helper, and the reason the offline test run is airtight.
- **`fetch` becomes `openai-php/client` pointed at OpenRouter.** The TypeScript hand-rolls the HTTP
  call. The same provider, the same default model (`~anthropic/claude-haiku-latest`), the same 80-token
  cap and the same prompt string — one less hand-rolled HTTP client, and the third arm of the
  offline-fallback seam becomes testable through the SDK's own `ClientFake`.
- **Fifteen small files in `src/` where TypeScript has three.** PSR-4 is one class per file; the record, the
  billing block, the clock seam, the summariser seam and the diagnostics sink each get their own.
  The three files a reader follows from the book — the tool, the server bootstrap, the client — are
  still three files.
- **`docs/components.png` and `docs/runtime.png` are not carried over.** Both name TypeScript
  identifiers (`McpServer`, `StdioServerTransport`, `console.error`), and `runtime.png` additionally
  draws the invalid-argument branch returning `isError`, which is exactly where this port differs.
  `docs/context.png` is language-neutral and is copied unchanged.

## Production notes

How this would change at scale, without changing what the example teaches:

- **`fetchCustomer()` would be a real query.** It returns a fixed record because the thing under
  test is the protocol, not the database. In production it is a SQL call or an internal HTTP call —
  and then the `ToolCallException` branch stops being unreachable and starts being the common path,
  which is the point of writing it now.
- **Large payloads would not travel inline.** Two text parts is right for a record this size; past
  a few kilobytes you return a `resource_link` and let the agent read it on demand, so the model's
  context is not spent on data it may not need.
- **Stdio would become Streamable HTTP.** One transport swap
  (`StreamableHttpTransport` behind a `php -S` or FPM front controller — ch16 does exactly this),
  plus the authentication, session store and rate limiting a network-facing server needs. Nothing
  in `TelemetryCapabilities` changes.
- **`customerId` would be authorised, not merely validated.** `minLength: 5` says the string is
  plausible; it says nothing about whether *this* caller may read *that* customer. A real server
  checks the session's tenant before the backend call, and returns the same in-band error shape when
  it fails, so the model gets a message it can act on rather than a stack trace.

## Environment variables

- `OPENROUTER_API_KEY` — optional; enables the LLM-generated summary. Absent → deterministic template.
- `OPENROUTER_MODEL` — optional; default `~anthropic/claude-haiku-latest`.
- `TELEMETRY_FAKE_NOW` — optional; pins `lastSeenAt` for reproducible output.

The defaults are OpenRouter's rolling aliases, which always point to the newest model of a family; the book prints `google/gemini-2.5-flash` and `google/gemini-2.5-pro`, which OpenRouter stopped serving in December 2026. Set the variable to pin a specific model.

## License

MIT — see [LICENSE](../../../LICENSE).
