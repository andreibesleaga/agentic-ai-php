# Chapter 16 — Future: Scalable, Self-Evolving

*Short orientation for the PHP port. Summarised in this repository's own words.*

## The core idea

An agent that only calls typed tools is safe and limited; an agent that only runs generated code is
capable and terrifying. The **hybrid** architecture is the admission that a useful agent needs both,
plus the discipline of knowing at every step which of the two it is on — because the two need
completely different containment. The second half of the chapter is about limits: an autonomous loop
with no cap does not fail loudly, it fails expensively at three in the morning. So the loop carries a
**token budget** and an **iteration cap**, and writes down *why* it stopped. That reflection goes to
the Chapter 6 Experience Buffer, which is what makes "self-evolving" more than a slide title.

## How it applies to this chapter's example

`hybrid-agent/` is that loop with three real collaborators. `src/HybridOrchestrator.php` runs it:
`src/Plan.php` / `Step.php` / `StepKind.php` are the hand-written schema boundary (a malformed
proposal becomes a trace entry, never a call); the budget is checked at the **top** of an iteration,
so the turn that overspends still finishes and the next one stops; a `tool` step goes to
`McpToolCaller` and an `exec` step to `AgentSandbox`; and `ReflectionWriter` appends one JSONL line on
exhaustion. Failures are values throughout — a non-zero exit, an unreachable server or a rate-limited
provider are all trace data, not exceptions. With no API key `OfflinePlanner` returns a fixed two-step
plan so a keyless run still exercises both branches; with no MCP server running, the tool step comes
back as `{"error": …}` and the run completes anyway.

`src/LocalSandbox.php` is the chapter's deliberate counter-example and is **intentionally
unhardened**: it runs the model's command through the host shell as the calling user, changing only
the working directory and a timeout. It exists so the demo runs on a laptop, and it is in the book to
make a point a paragraph cannot — a working directory is not a sandbox. The real answer is a
container per execution, and it is a one-line swap because the loop only ever sees `AgentSandbox`.

## The three ports side by side

| | TypeScript (original) | Python | PHP (this repo) |
| --- | --- | --- | --- |
| Plan schema | Zod `safeParse` | pydantic `model_validate` | hand-written `Plan::safeParse()` |
| Model client | `openai` SDK → OpenRouter | `openai` SDK → OpenRouter | `openai-php/client` → OpenRouter |
| MCP server | `@modelcontextprotocol/sdk`, fresh `McpServer` per HTTP request | FastMCP, `stateless_http=True` | **`mcp/sdk` 0.10.0**, fresh `Server` per request behind `php -S` |
| MCP client | `StreamableHTTPClientTransport` | `streamable_http_client` | `Mcp\Client\Client` + `HttpTransport` |
| Session handling | `sessionIdGenerator: undefined` | `stateless_http=True` | `FileSessionStore` — the spec's session id must survive the request |
| Bad arguments | in-band `isError: true` | in-band `isError: true` | JSON-RPC `-32602`, surfaced as an `{"error": …}` trace entry |
| Database | `bun:sqlite` | stdlib `sqlite3` | **PDO SQLite** |
| Sandbox | `child_process.exec` + a `kubectl exec` shim | `subprocess.run(shell=True)` | `proc_open` + `stream_select` deadline |
| Kubernetes tier | present (manifests, `kind`, e2e) | **excluded** | **excluded** |
| No API key | `getApiKey()` throws | offline planner | offline planner |
| Concurrency | `async`/`await` | `asyncio`, bridged at one edge | synchronous throughout; Fibers live inside the SDK |

Two rows repay a pause. **Statelessness** is where the SDKs disagree most: TypeScript and Python both
offer an explicit "no sessions" switch and `mcp/sdk` did not when this port was written (0.7.1; since
0.10.0 a server runs without sessions unless `Builder::setSession()` is called), so the PHP port keeps the
fresh-server-per-request design and gives the session store a file directory — the smallest honest
resolution. And the **sandbox** row is the one that matters least and teaches most: three different
process APIs, identical (absent) security properties, and the same warning attached to all three. The
`KubernetesSandbox` shim, the `infra/k8s/` manifests and the `bin/kind` binary are excluded in both
replicas — Python drew exactly the same line.
