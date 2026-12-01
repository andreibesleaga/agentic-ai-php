# personal-agent (PHP, Chapter 13 §13.10 — OS-Level Personal Agents) — Product Design

> Companion document for **Chapter 13 §13.10** of *Agentic AI Architectures: Multi-Agent System Patterns with TypeScript*, PHP port. Ported from the TypeScript original's [`docs/PRODUCT.md`](https://github.com/andreibesleaga/agentic-ai-architectures/tree/main/examples/ch13-advanced-agentic/personal-agent/docs/PRODUCT.md).

## 1. Summary

A local personal agent you can talk to from a terminal, which answers by reading files inside one
directory it is allowed to see — and refuses, in a way the model can read and apologise for,
everything outside it.

It is the smallest thing that is simultaneously all of Chapter 13's primitives: a state-machine
orchestrator, a sandboxed tool reached over a real protocol in a real subprocess, a multi-modal
first turn, an approval gate ahead of any spend, three hard caps on a runaway loop, and a trace of
every transition. Take any one of them away and the example stops being about the chapter.

The teaching point is **where the boundary lives**. Not in the prompt, not in the orchestrator, not
in a policy document — in forty lines of `Sandbox::resolve()` that every tool call goes through
before a file is opened, in a process that has no API keys in its environment and one directory in
its argv.

## 2. PRD — Product Requirements

- **Audience.** A reader of Chapter 13 who has seen "give the agent your filesystem" described and
  wants to see what containing it actually costs; a PHP developer looking for a template for an
  agent that touches a real machine.
- **Problem.** A personal agent is the case where the usual reassurances stop working. It runs on
  your hardware, under your credentials, with your files in reach, driven by text a stranger can
  send it. Every one of those is an attack surface, and none of them is fixed by a better prompt.
- **Goals.**
  (a) one directory, enforced by code, provably — including against symlinks and against `..`
  hidden behind a directory that does not exist;
  (b) no model tokens spent on a sender the operator has not approved;
  (c) a runaway loop that stops with a typed reason, not a bill;
  (d) every state transition observable as a span;
  (e) all of the above runnable and assertable offline, keyless, deterministically.
- **Non-goals.** Authentication (the pairing gate answers "has the operator seen this sender?", not
  "is this sender who they claim to be"), multi-user deployment, cross-run quotas, a second channel
  adapter, screen parsing, computer use, or a remote MCP transport. Chapter 15 externalises the
  policy boundary; Chapter 16 moves the transport.
- **Acceptance criteria (§13.10.1).** (a) the pairing gate refuses before any LLM or FS call;
  (b) every `tool_use` produces a `tool_result`, and a sandbox refusal is one of them;
  (c) an attached image reaches the model as a base64 `image` block; (d) the trace records
  `pairing.check → llm.call → tool.read_text_file → llm.call → result`; (e) an always-`tool_use`
  model is halted at `maxIterations`.

## 3. SPEC — Functional & Non-Functional

**Functional**

- `src/Sandbox.php` — `rootedAt(root)` and `resolve(path)`. Anchor → lexical normalisation →
  physical resolution → containment. Throws `SandboxViolation` naming the *requested* path, never
  the resolved one.
- `src/FsCapabilities.php` — three `#[McpTool]` methods: `read_text_file`, `list_directory`
  (defaulting to `.`), `write_text_file`. Each `#[Schema(minLength: 1)] string $path`. Each routes
  through `Sandbox::resolve()` and operates only on what it returns. Refusals become
  `ToolCallException`, which the SDK renders as `isError: true`.
- `src/FsServerFactory.php` + `src/fs-server.php` — `Server::builder()` with identity, instructions,
  a PSR-11 container holding the pre-built capability, and attribute discovery over `src/`; the
  stdio bootstrap takes the workspace root as `argv[1]`.
- `src/McpFsClient.php` — `Client::builder()`, a stdio transport spawning `PHP_BINARY src/fs-server.php`
  with an explicit six-variable environment allowlist. Implements `FileReader`, the one-method
  interface the orchestrator depends on.
- `src/Orchestrator.php` — `run(ChannelMessage, Telemetry): AgentResult`. Pairing gate, then the
  budgeted tool-use loop. Reads no environment variable, opens no file, owns no clock.
- `src/PairingGate.php`, `src/PairingManager.php`, `src/PairCli.php` — the allowlist, its JSON file
  (format shared with the TypeScript and Python ports), and the operator front end.
- `src/Budget.php`, `src/RunConfig.php` — the three caps and the fixed half of every model call: the
  §13.10 system prompt and the single tool definition, both verbatim from the original.
- `src/Telemetry.php` — `span(name, attrs, fn)`, one JSON line per span on STDERR.
- `src/Llm/` — the seam. `OfflineLlmClient` (the scripted two-turn trace), `SdkLlmClient` (the
  official `anthropic-ai/sdk`), `SafeLlmClient` (the first with the second as a net),
  `LlmClientFactory` (the one branch on `ANTHROPIC_API_KEY`).
- `src/CliChannel.php`, `src/AgentMessageHandler.php`, `src/AgentRuntime.php`, `bin/main.php` — the
  adapter, the per-message wiring, the composition root, the entry point.

**Non-functional**

- PHP 8.3, `declare(strict_types=1)`, PHPStan level 9 clean, PHPMD clean under the repository's
  tightened ruleset.
- Keyless-green: the whole suite passes and `bin/main.php` exits 0 with every provider key unset.
- Deterministic: no `time()`, no `rand()` in logic or assertions. Clocks and the pairing-code
  generator are injected; the e2e tier uses process spawning and handshakes, never sleeps.
- Under stdio, STDOUT carries JSON-RPC and reply text only. Diagnostics and spans go to STDERR.

## 4. User stories

1. *As a reader*, I run one command with no credentials and watch a real subprocess read a real
   file, so "the agent has a filesystem tool" stops being an abstraction.
2. *As a reader*, I ask for `../secrets.txt` and see the refusal come back as text the model then
   apologises for, so "sandboxed" stops being a claim in a README.
3. *As an operator*, I approve a new sender with one command and it takes effect on their next
   message, with nothing to restart.
4. *As an operator*, I cap a run's tokens, iterations and wall clock from the environment, and a
   model stuck in a tool loop stops with a reason I can read in the transcript.
5. *As a developer*, I swap `Telemetry` for a real OpenTelemetry SDK in Chapter 14 without touching
   a single call site.
6. *As a security reviewer*, I read one forty-line class and know exactly what the agent can reach.

## 5. Architecture

**Context.** A human at a terminal talks to `bin/main.php`. That process talks to Anthropic over
HTTPS (or to nobody, offline) and to a filesystem MCP server over stdio. The MCP server talks to
one directory. Nothing else is reachable from anywhere in the picture.

```
   human ──stdin/stdout──► bin/main.php ──HTTPS──► api.anthropic.com   (only with a key)
                                │
                                └──stdio JSON-RPC──► src/fs-server.php ──► AGENT_HOME/**
                                                       (no API keys in its environment)
```

**Components.**

```
CliChannel ──ChannelMessage──► AgentMessageHandler ──► Orchestrator
                                     │                     │
                                  Telemetry           PairingGate ──► PairingManager ──► pairing.json
                                                           │
                                                      LlmClient (Offline | Safe→Sdk)
                                                           │
                                                     ToolDispatcher ──► FileReader
                                                                             │
                                                                       McpFsClient
                                                                             │  stdio
                                                                       FsCapabilities ──► Sandbox
```

**Runtime — one message.** `pairing.check` (a file read; refuse here and nothing else runs) →
`llm.call` → the model asks for a path → `tool.read_text_file` (a JSON-RPC round trip to the child,
which resolves and contains the path before opening anything) → `llm.call` with the observation →
`result`. Between every step, one `Budget::spendIteration()`. Every arrow is a span.

## 6. Risks & mitigations

| Risk | Mitigation |
| ---- | ---------- |
| A containment check that looks right and is not | Three tiers of tests over the same rules: pure unit, over the protocol in-process, and across a real process boundary. The subtle cases (`nope/../../secrets.txt`, a symlink out, a sibling directory sharing the root's prefix) are named individually so a regression says which rule broke. |
| A handler writing to STDOUT and corrupting JSON-RPC | `Diagnostics` makes the rule an injectable object; two tests assert that every byte the server sent decoded as a JSON-RPC frame and that the diagnostic landed elsewhere. |
| A provider outage crashing the demo | The three-armed seam: no key, key + success, key + failure — the last two collapsing to the first's output. Tested against the nastiest real failure (a 200 without `content-type: application/json`, which surfaces as a `TypeError`). |
| A pre-1.0 SDK renaming things | `mcp/sdk` is pinned to exactly 0.10.0 and `anthropic-ai/sdk` to exactly 0.61.0; the API surface actually used is small and named in the README. |
| The write tool being mistaken for the agent's authority | The server publishes it; `RunConfig` does not offer it to the model. The README says so, and a test asserts the model is offered exactly one tool. |
| A reader pointing `AGENT_HOME` at something precious | The README's *Production notes* say it plainly; the shipped default is a fixture directory inside the example. |
