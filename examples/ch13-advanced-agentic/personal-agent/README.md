# personal-agent

Chapter 13 — OS-Level Personal Agents. PHP replica of
[`ch13-advanced-agentic/personal-agent`](https://github.com/andreibesleaga/agentic-ai-architectures/tree/main/examples/ch13-advanced-agentic/personal-agent)
in the [TypeScript original](https://github.com/andreibesleaga/agentic-ai-architectures).

Stack: the official **[`mcp/sdk`](https://github.com/modelcontextprotocol/php-sdk)** 0.10.0 (server + client)
and the official **[`anthropic-ai/sdk`](https://github.com/anthropics/anthropic-sdk-php)** 0.40 — both already
in the repo-root `composer.json`. No new dependency.

## What it demonstrates

The simplest local personal agent that exhibits every Chapter 13 primitive at once.

| Primitive | Where it lives |
| --------- | -------------- |
| **State-machine orchestrator** | `src/Orchestrator.php` — the §13.10.4 diagram as one method |
| **Filesystem sandbox** | `src/Sandbox.php` + `src/FsCapabilities.php` — this example's *own* MCP server, bound to `AGENT_HOME` |
| **MCP stdio client** | `src/McpFsClient.php` — spawns that server on `PHP_BINARY`, same recipe as ch12 |
| **Channel adapter** | `src/CliChannel.php` → one `ChannelMessage` the orchestrator cannot trace back to a transport |
| **Multi-modal** | base64 `image` content blocks forwarded to a vision-capable model |
| **DM-pairing gate** | `src/PairingManager.php` + `bin/pair.php` — no tokens spent on unapproved senders |
| **Per-run budget** | `src/Budget.php` — token / iteration / wall-clock caps, injectable clock |
| **OTel-shaped spans** | `src/Telemetry.php` — one JSON line per span on STDERR (Ch14 swaps in real OTel) |
| **The LLM seam** | `src/Llm/` — live / offline / safe clients behind one interface |

See [`docs/PRODUCT.md`](./docs/PRODUCT.md) for the PRD / SPEC / user stories / architecture, and
[`../THEORY.md`](../THEORY.md) for the chapter idea and the three-way comparison.

### The sandbox, which is the point

`src/fs-server.php` is a real MCP server launched as a real subprocess, bound to one directory.
Every path it is asked for goes through `Sandbox::resolve()` before a file is touched:

1. **Anchor** — a relative path is joined to the workspace root, so `notes.md` means
   `<root>/notes.md` and never "whatever the process' CWD happens to be". An absolute path is
   *not* rewritten into the sandbox; it is carried forward and rule 3 decides its fate.
2. **Normalise lexically** — `.` and `..` segments are collapsed *as text*, before the filesystem
   is consulted. Doing this first closes the `missing-dir/../../etc/passwd` hole: `realpath()`
   cannot resolve through a directory that does not exist, so an implementation that leans on it
   alone falls back to a prefix check on a string that still contains `..`.
3. **Resolve physically, then contain** — the longest existing ancestor goes through `realpath()`,
   which follows symlinks; any not-yet-existing tail is re-appended (it is `..`-free by rule 2).
   The result must be the root itself or sit under `root + "/"` — the trailing separator matters,
   or `/srv/agent-home-backup` would pass a prefix test against `/srv/agent-home`.

Rule 3 is the one that earns its keep: a symlink *inside* the workspace pointing at `/etc` is the
classic bypass, and every string-only check in the world lets it through. The proven refusals are
`../secrets.txt`, `sub/../../secrets.txt`, `nope/../../secrets.txt` (traversal hidden behind a
directory that does not exist), `/etc/passwd`, `..`, a symlink pointing out, a path *through* a
symlinked directory, a sibling directory sharing the root's name prefix, and the empty path —
each pinned in `tests/Unit/SandboxTest.php`, again over the protocol in
`tests/Integration/FsMcpProtocolTest.php`, and again across a real process boundary in
`tests/E2E/StdioSpawnTest.php`. Refusals come back as `isError: true` **text**, never as bytes and
never as a crash, so the model can apologise instead of the session dying.

## File map

```
src/
├── Sandbox.php            # the containment rule — the security boundary, ~40 lines
├── FsCapabilities.php     # the three #[McpTool] methods: read / list / write
├── FsServerFactory.php    # assembles the MCP Server (discovery + container)
├── fs-server.php          # stdio bootstrap; workspace root as argv[1]
├── McpFsClient.php        # the stdio client that spawns it; implements FileReader
├── Orchestrator.php       # run(msg, telemetry): pairing → llm → tool → llm, under budget
├── PairingGate.php        # §13.10.1 (a) — the cheapest check, first
├── ToolDispatcher.php     # §13.10.1 (b) — every tool_use gets a tool_result
├── Conversation.php       # ChannelMessage → the first Anthropic turn (text + image)
├── RunConfig.php          # system prompt, tool definition, caps, clock
├── Budget.php             # token / iteration / wall-clock caps
├── Telemetry.php          # OTel-shaped JSON span emitter (STDERR)
├── PairingManager.php     # the JSON allowlist; PairCli.php is the operator front end
├── CliChannel.php         # stdin/stdout adapter
├── AgentRuntime.php       # the composition root
└── Llm/                   # the seam: Offline / Sdk / Safe clients + the SDK mappers
bin/
├── main.php               # entry point
└── pair.php               # operator CLI: list / approve / approve-code / revoke
tests/
├── Unit/                  # sandbox, budget, telemetry, pairing, offline model, orchestrator (a)–(e)
├── Integration/           # the MCP server in-process; the Anthropic wire format over a PSR-18 mock
└── E2E/                   # real proc_open spawn; bin/*.php as processes; the live smoke test
agent-home/                # the shipped sandbox-root fixture (default AGENT_HOME)
```

## Run offline

No environment variables needed — this is the default.

```bash
echo "what's in notes.md?" | php examples/ch13-advanced-agentic/personal-agent/bin/main.php
```

Or interactively (Ctrl-D to exit):

```bash
php examples/ch13-advanced-agentic/personal-agent/bin/main.php
> what's in notes.md?
[offline mode] You asked: "what's in notes.md?". The file contains:
# Project Notes
…
```

Replies go to STDOUT; spans and the boot banner go to STDERR — the same split the MCP transport
requires one process further down:

```
[agent] sandboxed to …/agent-home; server tools: list_directory, read_text_file, write_text_file
{"span":"pairing.check","attrs":{"channel":"cli","fromId":"local-cli"},"ms":0.34}
{"span":"llm.call","attrs":{"model":"claude-haiku-4-5","iteration":1},"ms":0.91}
{"span":"tool.read_text_file","attrs":{"path":"notes.md"},"ms":77.68}
{"span":"llm.call","attrs":{"model":"claude-haiku-4-5","iteration":2},"ms":0.04}
{"span":"result","attrs":{"ok":true,"length":738},"ms":0.002}
```

The file really was read through the MCP server subprocess. Only the model is scripted.

## Run live

```bash
cp examples/ch13-advanced-agentic/personal-agent/.env.example \
   examples/ch13-advanced-agentic/personal-agent/.env
export ANTHROPIC_API_KEY=sk-ant-…
php examples/ch13-advanced-agentic/personal-agent/bin/main.php
```

| Variable | Effect |
| -------- | ------ |
| `ANTHROPIC_API_KEY` | Unset → the deterministic scripted trace. Set → real vision + tool-use calls. |
| `ANTHROPIC_MODEL` | Model id. Default `claude-haiku-4-5` (the TypeScript original's). |
| `AGENT_HOME` | The sandbox root. Default: this example's `agent-home/`. |
| `PAIRING_FILE` | Where the allowlist lives. Default: this example's `pairing.json`. |
| `BUDGET_MAX_TOKENS` / `BUDGET_MAX_ITERATIONS` / `BUDGET_MAX_WALLCLOCK_MS` | Caps; defaults 50000 / 6 / 30000. |

### Pairing, end to end

The local terminal is approved at boot, so the CLI just works. Any other sender is refused until
the operator approves it:

```bash
php examples/ch13-advanced-agentic/personal-agent/bin/pair.php list
php examples/ch13-advanced-agentic/personal-agent/bin/pair.php approve telegram 123456789
php examples/ch13-advanced-agentic/personal-agent/bin/pair.php approve-code AB12CD
php examples/ch13-advanced-agentic/personal-agent/bin/pair.php revoke telegram 123456789
```

Exit codes: `0` fine, `1` unknown code, `2` bad usage. The agent reloads `pairing.json` on every
message, so an approval takes effect on the sender's next message with nothing to restart — and
the file format is byte-compatible with the TypeScript and Python ports.

## Test

```bash
# offline, keyless, no network (this is what CI runs)
php vendor/bin/phpunit --testsuite ch13

# live smoke: real model + real MCP server subprocess
ANTHROPIC_API_KEY=sk-ant-… php vendor/bin/phpunit --group live --testsuite ch13
```

`tests/Unit/Orchestrator*Test.php` is the case-for-case port of the TypeScript
`orchestrator.test.ts` and pins every §13.10.1 acceptance criterion:

- **(a)** an un-paired sender returns `pairing_required` with **zero** LLM and FS calls;
- **(b₁)** an approved sender's `read_text_file` dispatch produces an answer quoting the file;
- **(b₂)** a `..` path is refused, surfaced as `tool_result.isError`, and the next turn refuses —
  never raw bytes, never a crash;
- **(c)** a message with `imageBase64` puts an Anthropic `image` block on the wire with the right
  `media_type` (asserted on the real request body in `tests/Integration/SdkLlmClientTest.php`);
- **(d)** the trace records `pairing.check → llm.call → tool.read_text_file → llm.call → result`;
- **(e)** an always-`tool_use` model is halted at `maxIterations` with `budget_exceeded`.

## Architecture (the §13.10.4 state diagram)

```
ChannelMessage ─► pairing.check ─► (rejected) pairing_required
                       │
                       ▼ (approved)
                  llm.call ────────────────► result (ok)
                       │ (tool_use)
                       ▼
            tool.read_text_file (MCP) ────► back to llm.call
                       │
                       ▼ (sandbox reject / budget exhaust)
                isError tool_result / budget_exceeded
```

Every arrow is one `Telemetry::span(name, attrs, fn)` call in `src/Orchestrator.php`.

## Simplifications vs the TypeScript version

- **CLI channel only — the Telegram adapter is dropped, deliberately.** The TypeScript original
  ships a grammY long-polling adapter and the Python port keeps one behind an optional extra. This
  port drops it outright. The chapter's lesson is that the orchestrator cannot tell its channels
  apart, and a *second* adapter is how the original demonstrates that; here the CLI adapter carries
  the proof on its own, because `ChannelMessage` is the only thing the orchestrator ever sees and
  `tests/Unit/CliChannelTest.php` pins its shape. Adding Telegram would mean a new runtime
  dependency and a credential no reader can exercise offline, in exchange for a claim already
  tested. This is a three-way difference on purpose: TypeScript ships it, Python makes it optional,
  PHP declines it. The `Channel::Telegram` *enum case* stays, because it is half of every key in
  `pairing.json` and that file is shared byte for byte across all three ports.
- **The MCP filesystem server is ours, not npm's, and it has three tools.** The TypeScript
  `fs-mcp.ts` is only a *client*: it spawns `@modelcontextprotocol/server-filesystem` with `bunx`,
  so the sandbox rule the chapter teaches lives in someone else's package. This port ships the
  server (`src/FsCapabilities.php` + `src/Sandbox.php`), which is what makes the containment rule
  directly unit-testable. By design it publishes **three** tools — `read_text_file`,
  `list_directory`, `write_text_file` — where the Python port publishes two. The orchestrator still
  offers the model exactly one of them, `read_text_file`, matching the original's read-only system
  prompt: the server is a capability with a boundary, `RunConfig` is the policy about how much of
  it this agent gets.
- **A schema violation is a JSON-RPC `-32602`, not an in-band `isError`.** The TypeScript SDK folds
  argument-validation failures into the tool result; `mcp/sdk` answers them at the protocol level,
  before the handler runs. Sandbox refusals — the ones the model needs to read — are still in-band.
- **`ChannelMessage` has no `reply` callback.** In TypeScript and Python the message carries the
  function that answers it. Here `MessageHandler` *returns* the reply text and the adapter that
  produced the message delivers it, so the inbound DTO stays a plain value and a channel test needs
  no agent behind it.
- **`AgentResult` is one class with two named constructors,** not a discriminated union
  (TypeScript) or two dataclasses (Python). `reason === null` means the run answered, so `ok` is
  derived rather than stored and the two fields cannot disagree. Field names and the `reason` set
  are identical across the three ports.
- **The Anthropic client degrades instead of raising.** The TypeScript client lets a provider error
  propagate into `reason: "llm_error"`. This repository's house invariant is stricter — a key that
  is present but whose call fails must produce the *same* deterministic output as no key at all —
  so `SafeLlmClient` falls back to `OfflineLlmClient`. The orchestrator's `llm_error` path is kept
  and tested (any injected client that throws still produces it).
- **Clocks and code generators are injected.** `Budget` and `Telemetry` take a `MillisecondClock`
  (`hrtime()` in production, a fake in tests) instead of calling `Date.now()`, and `PairingManager`
  takes a `CodeGenerator`. No test asserts on wall time, and none sleeps.
- **Everything is synchronous.** PHP has no `async` keyword and does not need one here: `mcp/sdk`
  runs its request loop on Fibers internally, so the client calls and the handlers are ordinary
  blocking PHP. The TypeScript original's promise chain in the CLI adapter — needed because Node's
  `readline` fired queued `line` events concurrently — is simply gone; `while (fgets(...))` is
  ordered by construction.
- **No diagram PNGs.** The TypeScript example ships four; `docs/PRODUCT.md` describes the same
  views in text and ASCII.
- **Out of scope, as in the original.** OmniParser screen parsing (§13.5.2), Anthropic Computer
  Use, NVIDIA OpenShell sandbox creation, evolutionary swarms and the AP2 wallet build on this
  chassis but are excluded by the §13.10.1 PRD itself.

## Production notes

- **`AGENT_HOME` is the entire security boundary.** Point it at a directory the agent may lose. The
  `write_text_file` tool is real, and this example does not version what it overwrites.
- **The pairing allowlist is a file, not an identity system.** It answers "has the operator seen
  this sender before?", not "is this sender who they claim to be". A hostile channel that can forge
  a `fromId` defeats it; Chapter 15 moves the policy boundary out of process for that reason.
- **The budget bounds one run, not one day.** Nothing here caps spend across runs. A real
  deployment adds a per-sender quota above this loop.
- **STDOUT belongs to the protocol under stdio.** One stray `echo` in a handler corrupts the
  JSON-RPC stream and the host's parser gives up mid-session. `Diagnostics` exists to make that
  rule an object rather than a comment.

## Where this slots into the book

| Chapter | Connection |
| ------- | ---------- |
| Ch 4 §4.8 `research-loop` | The Anthropic tool-use loop pattern this orchestrator extends. |
| Ch 12 §12.9 `enterprise-telemetry` | The MCP stdio server/client recipe reused here verbatim. |
| Ch 14 | `Telemetry` becomes a real OpenTelemetry SDK; the call sites do not change. |
| Ch 15 `compliance-proxy` | The policy boundary (allowlist + content safety) moves out of process. |
| Ch 16 §16.7 | This same orchestrator, wrapped in a Kubernetes Agent Sandbox. |

## License

MIT — see [LICENSE](../../../LICENSE).

A real deployment must tell users they are talking to an AI system (EU AI Act Article 50(1)); this example does not.
