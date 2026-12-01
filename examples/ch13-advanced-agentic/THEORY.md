# Chapter 13 — OS-Level Personal Agents

*Short orientation for the PHP port. Summarised in this repository's own words.*

## The core idea

Chapter 13 is where an agent stops being a chat window and becomes a process on your machine: it runs
under your user account, reads your files, and takes instructions from text anyone who can reach the
channel is able to send. There is no server boundary to hide behind and no way to make "be careful" a
property of the prompt. So the answer is structural — **capability, not caution**. Whatever the model
asks for, the agent can only reach what a containment check permits, and that check is code a
reviewer can read in one sitting. Three guardrails ring it: an approval gate, a per-run budget, and a
span for every transition. The multi-channel part is the same idea from the other side: normalise
every inbound message into one shape and the guardrails cannot drift between transports.

## How it applies to this chapter's example

`personal-agent/` is one orchestrator method implementing the §13.10.4 state machine — pairing gate
(`PairingGate`, `PairingManager`), then a tool-use loop bounded by `Budget`, every arrow wrapped in a
`Telemetry` span. The model is offered exactly one tool, `read_text_file`; behind it sits a
filesystem MCP server this example ships itself (`src/FsCapabilities.php`, `src/fs-server.php`),
launched as a subprocess with one directory in its argv and no API keys in its environment.

The load-bearing forty lines are `Sandbox::resolve()`. A relative path is anchored to the workspace
root rather than the process' CWD; `.` and `..` are collapsed *lexically first*; the longest existing
ancestor then goes through `realpath()`; and the result must sit under `root + "/"`. Each step closes
a specific hole — lexical-first closes `missing-dir/../../etc/passwd`, which defeats any check built
on `realpath()` alone; `realpath()` catches a symlink *inside* the workspace pointing at `/etc`; and
the trailing separator stops `/srv/agent-home-backup` passing for `/srv/agent-home`. Every handler
operates on the string `resolve()` returned, never the caller's. A refusal is not an exception: it
returns as an ordinary turn carrying `isError` and the reason — never the bytes — so the model
apologises instead of the session dying. `tests/Unit/SandboxTest.php` is where all of that is pinned.

## The three ports side by side

| | TypeScript (original) | Python | PHP (this repo) |
| --- | --- | --- | --- |
| Model SDK | `@anthropic-ai/sdk` | `anthropic` | **`anthropic-ai/sdk` 0.40** (official) |
| MCP | `@modelcontextprotocol/sdk` | `mcp` (FastMCP) | **`mcp/sdk` 0.10.0** (official) |
| Filesystem server | **none — spawns `@modelcontextprotocol/server-filesystem` via `bunx`** | its own, `fs_mcp.py` (2 tools) | its own, `FsCapabilities` (**3 tools**: read / list / write) |
| Containment | in someone else's npm package | `Path.resolve()` + `is_relative_to` | lexical `..` collapse **then** `realpath()` + separator-aware prefix |
| In-band refusal | `{ isError: true }` from the server | exception → `isError` | `throw new ToolCallException` — and only that type |
| Channels | Telegram (grammY) + CLI | Telegram (optional extra) + CLI | **CLI only — Telegram dropped by decision** |
| Result type | discriminated union on `ok` | two frozen dataclasses | one class, two named constructors, `ok` derived from `reason === null` |
| Concurrency | async/await | asyncio | **synchronous; Fibers inside the MCP SDK** |
| Clock | `Date.now()` | injected `Clock` callable | injected `MillisecondClock` (`hrtime()` in production) |
| Provider failure | propagates to `llm_error` | falls back to the offline trace | falls back to the offline trace; catches `\Throwable`, because a 200 without `content-type: application/json` arrives as a `TypeError` |

Two rows carry the argument. The **filesystem-server** row is why the ports diverge at all: the
original teaches the sandbox rule while delegating it to a package, so both replicas write the server
themselves and the rule becomes testable. The **channels** row is a deliberate three-way split —
TypeScript ships Telegram, Python makes it an optional extra, PHP declines it. The chapter's point is
that the orchestrator cannot tell its channels apart and only ever sees `ChannelMessage`; a second
adapter demonstrates that, but so does one adapter plus a test on the shape it produces, at the cost
of a credential no reader can exercise offline.
