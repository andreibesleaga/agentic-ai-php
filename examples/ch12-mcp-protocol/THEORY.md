# Chapter 12 — The Model Context Protocol

*A one-page orientation for the PHP port. Summarised in this repository's own words; the chapter
itself is the authority.*

## The core idea

Before MCP, every integration between an agent and a capability was bespoke. A tool that let a model
read a customer record had to be re-declared for each model's function-calling dialect, re-wired for
each orchestration framework, and re-implemented for each host application. N hosts × M tools meant
N×M adapters, and none of them were reusable.

The Model Context Protocol replaces that with **one wire contract**: a JSON-RPC session between a
*host* (the application holding the model) and a *server* (the process holding the capability). The
server advertises what it can do; the host discovers it at runtime and calls it. Neither side needs
to know the other's language, framework or deployment. N + M, not N × M.

Two properties do most of the work:

- **Discovery is dynamic.** A host calls `tools/list` and gets names, descriptions and JSON Schemas.
  Nothing about the tool is compiled into the host, which is why the same host binary can drive a
  server written this afternoon.
- **Errors are in-band.** A tool that fails returns a normal result carrying `isError: true` and a
  human-readable message, not a transport exception. The model *reads* the failure and can correct
  itself — retry with a different argument, ask the user, give up gracefully. An exception that
  kills the session teaches the model nothing.

## The pattern

```
host ──initialize──▶ server        capability negotiation; the server names itself
     ◀─capabilities─                and may attach usage instructions
host ──tools/list──▶ server        discovery: names + descriptions + JSON Schemas
     ◀────tools─────
host ──tools/call──▶ server        invocation; arguments validated against the published schema
     ◀────content───                text / image / resource parts, plus isError when it went wrong
```

The §12.9 example puts one tool behind that loop — `fetch_customer_telemetry`, taking a
`customerId` of at least five characters and an optional `includeBilling` flag, returning a summary
sentence and a JSON payload.

Three implementation rules travel with the pattern, and every port here observes them:

1. **The signature is the schema.** Declare the parameters once, in the host language, and let the
   SDK derive the JSON Schema *and* the runtime validation from that single declaration. Two copies
   of a contract is one copy too many.
2. **Under stdio, STDOUT belongs to the protocol.** Newline-framed JSON-RPC and nothing else. A
   single stray `console.log` / `print` / `echo` in a handler corrupts the stream and the host's
   parser gives up mid-session. Diagnostics go to STDERR.
3. **Fail in-band.** Return the error to the model; do not throw it at the transport.

## The three ports side by side

| | TypeScript (original) | Python | PHP (this repo) |
| --- | --- | --- | --- |
| SDK | `@modelcontextprotocol/sdk` 1.29 | `mcp` (FastMCP) 1.x | **`mcp/sdk` 0.7.0** (official; Symfony + PHP Foundation + MCP maintainers) |
| Tool declaration | `server.registerTool(name, { description, inputSchema }, handler)` | `@mcp.tool(name=…, description=…)` decorator | `#[McpTool(name:, description:)]` attribute on a method |
| Schema source | a Zod `ZodRawShape`: `{ customerId: z.string().min(5) }` | type annotations + `Annotated[str, Field(min_length=5)]` | parameter types + `#[Schema(minLength: 5)]` attribute |
| Registration | explicit call at import time | decorator at import time | **directory scan for the attribute** (`setDiscovery()`), with the handler instance supplied through a PSR-11 container |
| Server transport | `new StdioServerTransport()` | `mcp.run(transport="stdio")` | `new StdioTransport()` |
| In-band error | `return { isError: true, content: [...] }` | return a `CallToolResult(isError=True, …)` | **`throw new ToolCallException(...)`** — and only that type; the SDK converts it |
| Schema violation | folded into `isError: true` | folded into `isError: true` | **JSON-RPC `-32602`**, not `isError` (see the example's README) |
| Result shape | `{ content: [...] }` | `structured_output=False` to keep `content` only | return a `CallToolResult`, else the SDK also mirrors it into `structuredContent` |
| Client | `new Client(...)` + `StdioClientTransport({ command, args })` | `stdio_client(StdioServerParameters(...))` + `ClientSession` | `Client::builder()` + `StdioTransport(command: PHP_BINARY, args: [...])` |
| Child environment | `getDefaultEnvironment()` allowlist | `get_default_environment()` allowlist | hand-rolled allowlist passed to `proc_open` (`TelemetryDemo::childEnvironment()`) |
| Determinism | `new Date().toISOString()` — drifts run to run | fixed instant via `TELEMETRY_FAKE_NOW` | injected `Clock`, same `TELEMETRY_FAKE_NOW` variable |
| Diagnostics | `console.error` | `print(..., file=sys.stderr)` | `Diagnostics` writing to an injected stream (STDERR in production) |
| Concurrency model | async/await | asyncio | **synchronous, with PHP Fibers inside the SDK** — the transport drives the loop, the handler stays plain |

The comparison worth carrying away is the last row plus the first two. PHP has no async keyword and
does not need one here: `mcp/sdk` runs the request loop on Fibers internally, so a capability method
is ordinary blocking PHP. And where TypeScript reaches for a schema *library* and Python for the
type system it already had, PHP reaches for **attributes** — the same "declare it once, next to the
thing it describes" instinct, expressed with the language's own metadata syntax.

## Where the chapter goes next in this repository

- **ch13** (`personal-agent`) ships its own filesystem MCP server: the same stdio pattern, three
  tools, and a sandbox check that throws `ToolCallException` when a path escapes the workspace.
- **ch16** (`hybrid-agent`) swaps the transport for Streamable HTTP behind a front controller,
  which is where the statelessness of an MCP server starts to matter.

Both reuse the recipe established here, which is why this example spells out the SDK's API surface
in its README rather than leaving it implicit.
