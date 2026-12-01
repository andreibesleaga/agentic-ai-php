# Chapter 12 — The Model Context Protocol

*Short orientation for the PHP port. Summarised in this repository's own words.*

## The core idea

Before MCP, every agent-to-capability integration was bespoke: N hosts × M tools meant N×M adapters,
none reusable. MCP replaces that with **one wire contract** — a JSON-RPC session between a *host*
(which holds the model) and a *server* (which holds the capability). The server advertises what it
can do, the host discovers it at runtime and calls it. N + M, not N × M.

Two properties carry most of the value. **Discovery is dynamic** — `tools/list` returns names,
descriptions and JSON Schemas, so nothing about a tool is compiled into the host. And **errors are
in-band** — a failing tool returns a normal result carrying `isError: true`, which the model can
*read* and correct itself from; a transport exception just kills the session and teaches it nothing.

## How it applies to this chapter's example

`enterprise-telemetry/` puts a single tool behind that loop: `fetch_customer_telemetry`, taking a
`customerId` of at least five characters plus an optional `includeBilling` flag, and returning a
summary sentence with a JSON payload. `src/TelemetryCapabilities.php` is the tool, `src/server.php`
the stdio bootstrap, and the client mirrors the TypeScript `client.ts`.

Three rules travel with the pattern and every port observes them: **the signature is the schema**
(declare parameters once and derive both JSON Schema and validation from them); **under stdio,
STDOUT belongs to the protocol** (one stray `echo` corrupts the stream — diagnostics go to STDERR);
and **fail in-band** rather than throwing at the transport.

## The three ports side by side

| | TypeScript (original) | Python | PHP (this repo) |
| --- | --- | --- | --- |
| SDK | `@modelcontextprotocol/sdk` | `mcp` (FastMCP) | **`mcp/sdk` 0.10.0** (official) |
| Tool declaration | `server.registerTool(...)` | `@mcp.tool(...)` decorator | `#[McpTool]` attribute on a method |
| Schema source | Zod: `z.string().min(5)` | `Annotated[str, Field(min_length=5)]` | `#[Schema(minLength: 5)]` attribute |
| Registration | explicit call at import | decorator at import | directory scan for the attribute |
| In-band error | `return { isError: true, … }` | `CallToolResult(isError=True)` | `throw new ToolCallException(...)` — only that type |
| Schema violation | folded into `isError` | folded into `isError` | JSON-RPC `-32602`, not `isError` |
| Determinism | `new Date()` — drifts | fixed instant via `TELEMETRY_FAKE_NOW` | injected `Clock`, same variable |
| Concurrency | async/await | asyncio | **synchronous; Fibers inside the SDK** |

The last row is the one worth carrying away: PHP has no `async` keyword and does not need one here —
the SDK runs the request loop on Fibers, so a capability method is ordinary blocking PHP. And where
TypeScript reaches for a schema *library* and Python for the type system it already had, PHP reaches
for **attributes** — the same "declare it once, next to the thing it describes" instinct in the
language's own metadata syntax.

## Where this goes next

**ch13** ships its own filesystem MCP server (same stdio pattern, three tools, sandbox checks that
throw `ToolCallException` on escape). **ch16** swaps the transport for Streamable HTTP behind a front
controller, which is where an MCP server's statelessness starts to matter.
