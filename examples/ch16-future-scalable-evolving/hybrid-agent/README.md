# hybrid-agent (Chapter 16 §16.7 — Future: Scalable, Self-Evolving)

PHP port of the TypeScript original at
[`agentic-ai-architectures/examples/ch16-future-scalable-evolving/hybrid-agent`](https://github.com/andreibesleaga/agentic-ai-architectures/tree/main/examples/ch16-future-scalable-evolving/hybrid-agent).

The chapter's integration example: a **cloud model plans**, a **typed MCP tool reads data**, and a
**sandbox runs whatever could not be typed** — with a token budget, an iteration cap, and a
reflection written to the §6.4 Experience Buffer when either runs out.

## Product design

See [`docs/PRODUCT.md`](./docs/PRODUCT.md) for the PRD / SPEC / user stories / architecture, and
[`../THEORY.md`](../THEORY.md) for the chapter idea and the three-language comparison.

## What it demonstrates

"Hybrid" is two dispatch branches in one loop, and knowing which one you are on:

| Step | Route | Why |
| ---- | ----- | --- |
| `{"kind":"tool"}` | the MCP server, over Streamable HTTP | arguments are schema-validated before the query runs; the call is auditable and replayable |
| `{"kind":"exec"}` | `LocalSandbox` | arbitrary shell text nobody can validate in advance, so it needs isolation instead |

Around those two branches:

| Concern | Where |
| ------- | ----- |
| Typed plan (§16.7.4) | [`src/Plan.php`](./src/Plan.php) + [`src/Step.php`](./src/Step.php) — `Plan::safeParse()` is the Zod `safeParse` boundary; nothing unvalidated reaches a collaborator |
| The loop (§16.7.4) | [`src/HybridOrchestrator.php`](./src/HybridOrchestrator.php) |
| Caps (§16.7.1 c) | [`src/RunLimits.php`](./src/RunLimits.php) — 20 000 tokens, 5 iterations |
| Reflection on exhaustion (§16.7.1 d) | [`src/ReflectionWriter.php`](./src/ReflectionWriter.php) — one JSONL line, append-only |
| Localized data (§16.7.7) | [`src/OrdersCapabilities.php`](./src/OrdersCapabilities.php) — `query_orders` over PDO SQLite |
| Sandbox (§16.7) | [`src/LocalSandbox.php`](./src/LocalSandbox.php) — **deliberately unsafe; read the warning below** |
| Offline-fallback seam | [`src/OfflinePlanner.php`](./src/OfflinePlanner.php) / [`src/OpenRouterPlanner.php`](./src/OpenRouterPlanner.php) |

The MCP half is built on the **official PHP MCP SDK**
([`mcp/sdk`](https://github.com/modelcontextprotocol/php-sdk) — a Symfony / PHP Foundation / MCP
maintainer collaboration), pinned to **0.10.0**:

| Concern | `mcp/sdk` API used here |
| ------- | ----------------------- |
| Tool declaration | `#[McpTool(name:, title:, description:)]` on a plain PHP method |
| Input schema | `#[Schema(pattern: …)]` and `#[Schema(minimum: 1, maximum: 50)]` on the parameters |
| Registration | `Server::builder()->setDiscovery(__DIR__, ['.'])` scans `src/` for the attribute |
| Handler instance | `Mcp\Server\Capability\Registry\Container::set()` — the capability keeps its constructor dependency |
| Server transport | `Mcp\Server\Transport\StreamableHttpTransport`, behind a `php -S` front controller |
| Session store | `Mcp\Server\Session\FileSessionStore` — see *Simplifications* |
| In-band error | `throw new Mcp\Server\Exception\ToolCallException(...)` — the only type the SDK turns into `isError` |
| Client | `Mcp\Client\Client::builder()`, `connect(new Mcp\Client\Transport\HttpTransport($endpoint))`, `callTool()` |

## ⚠️ `LocalSandbox` is deliberately unsafe

**Do not copy it into anything that faces a real model.** It hands the command to `/bin/sh` as a
string, so pipes, `$(…)`, backticks, `&&` and `$VAR` all expand, and the process runs as the user who
started PHP with that user's network, environment and file system. The only two things it changes
are the working directory (a throwaway temp dir) and a wall-clock timeout.

That is the lesson, not an oversight — the book uses this class as an example of what *not* to ship.
A working directory is not a sandbox. The isolation story of §16.7 is a **pod per execution**, and
swapping one in is a constructor change because the orchestrator only ever sees the
[`AgentSandbox`](./src/AgentSandbox.php) interface. `tests/Unit/LocalSandboxTest.php` pins the
unhardened behaviour on purpose, so nobody "fixes" it by accident.

## Module layout

```
src/
├── HybridOrchestrator.php  # the loop: plan → dispatch → repeat, with the two caps
├── RunState.php            # the loop's own bookkeeping (trace, tokens, iterations)
├── HybridContext.php       # the manuscript's `ctx`: planner + sandbox + mcp + limits
├── HybridResult.php        # the typed outcome; `reason === null` IS success
├── ExhaustionReason.php    # budget-exhausted | iteration-cap
├── Plan.php / Step.php / StepKind.php   # the §16.7.4 schema boundary, hand-written
├── Planner.php             # the one LLM touchpoint
├── OfflinePlanner.php      #   ... arm 1: deterministic, offline, both dispatch arms exercised
├── OpenRouterPlanner.php   #   ... arms 2+3: live via openai-php/client, degrading on any throw
├── PlannerFactory.php      # the only class that turns a key into a client
├── AgentSandbox.php        # what the loop needs from a sandbox, and nothing more
├── LocalSandbox.php        # proc_open + timeout — INTENTIONALLY UNHARDENED
├── McpToolCaller.php       # `ctx.mcp.callTool(tool, args)`, as an interface
├── HttpMcpClient.php       # the official SDK client over Streamable HTTP
├── OrdersCapabilities.php  # the #[McpTool] method — the whole tool contract
├── OrdersRepository.php    # one parameterised read, three projected columns
├── OrdersSeeder.php        # 50 synthetic orders, a pure function of the index
├── OrdersServerFactory.php # Server::builder() wiring
├── server.php              # the `php -S` front controller
├── Reflection.php / ReflectionWriter.php  # the §6.4 Experience Buffer hook
├── Config.php / PlannerSettings.php / RunLimits.php  # the environment, read once
├── SystemClock.php         # the one impure reading, behind PSR-20
└── HybridAgentCli.php      # the CLI, as a class, so it is testable in-process
bin/
└── main.php                # repo-standard entry point
tests/
├── Support/                # three fakes, a fixed clock, and the `php -S` launcher
├── Unit/                   # schemas, config, reflection, the seeder, the sandbox
├── Integration/            # the orchestrator against fakes; the live planner arm via ClientFake
└── E2E/                    # a real `php -S` MCP server; `bin/main.php` as a process
```

## Run offline

```bash
# from the repo root
php examples/ch16-future-scalable-evolving/hybrid-agent/bin/main.php
php examples/ch16-future-scalable-evolving/hybrid-agent/bin/main.php "list the recent orders"
```

Exits `0` with no API key set **and with no MCP server running** — an unreachable endpoint becomes an
`{"error": …}` entry in the trace rather than a crash, which is the honest thing for a trace to say:

```
goal: Use the query_orders MCP tool to list 3 orders for customer 00000000-0000-0000-0000-000000000001. Then return done.
mode: offline (deterministic planner)
mcp:  http://127.0.0.1:8080/mcp

--- result ---
{
    "ok": true,
    "reason": null,
    "trace": [
        { "tool": "query_orders", "args": {...}, "result": { "error": "...Could not connect..." } },
        { "exec": "echo done", "result": { "stdout": "done\n", "stderr": "", "exitCode": 0, "tokensUsed": 0 } }
    ],
    "iterations": 1,
    "totalTokens": 29
}
reflections: ./reflections.jsonl
```

To see real rows, start the MCP server in another shell first:

```bash
php -S 127.0.0.1:8080 -d output_buffering=0 \
    examples/ch16-future-scalable-evolving/hybrid-agent/src/server.php
```

It seeds `data/local.db` with 50 synthetic orders on first boot (idempotent), then serves
`query_orders` over Streamable HTTP at `/mcp`.

## Run live (env vars)

```bash
cp examples/ch16-future-scalable-evolving/hybrid-agent/.env.example \
   examples/ch16-future-scalable-evolving/hybrid-agent/.env   # then fill in a key
OPENROUTER_API_KEY=sk-or-… php examples/ch16-future-scalable-evolving/hybrid-agent/bin/main.php
```

With a key set, the plan comes from `~google/gemini-flash-latest` on OpenRouter (override with
`OPENROUTER_MODEL`) in JSON-object mode, using the TypeScript original's system prompt verbatim. Any
provider failure degrades silently to the offline plan — see [`.env.example`](./.env.example).

## Run with a local model (Ollama)

You can run this example against a free model on your own machine, with no account and no cost. Ollama exposes an OpenAI-compatible endpoint, and `OPENROUTER_BASE_URL` points the client at it. The address must use https, or plain http to this machine only; any other address is refused, because the API key goes with every request.

```bash
ollama pull gemma3:4b
export OPENROUTER_BASE_URL=http://localhost:11434/v1
export OPENROUTER_API_KEY=ollama      # any non-empty value; Ollama ignores it
export OPENROUTER_MODEL=gemma3:4b
# terminal 1: the MCP server
php -S 127.0.0.1:8080 -d output_buffering=0 examples/ch16-future-scalable-evolving/hybrid-agent/src/server.php
# terminal 2: the agent
php examples/ch16-future-scalable-evolving/hybrid-agent/bin/main.php
```

A small local model is slower and less reliable than a hosted one. With `gemma3:4b` the planner returned a valid one-step plan, the MCP tool returned three orders, and the run ended with `ok: true` in about three seconds. If the model returns something that is not a valid plan, the loop retries, and a failed call falls back to the offline plan. The measured runs are in [results/local-model-2026-12-19.md](../../../results/local-model-2026-12-19.md), and the failure patterns are in [docs/FAILURE-MODES.md](../../../docs/FAILURE-MODES.md#local-model). Live runs are never part of the test suite.

## Test

```bash
# from the repo root
php vendor/bin/phpunit --testsuite ch16
```

57 tests, keyless, offline, deterministic — about eight seconds, nearly all of it process spawning.

| Tier | What runs | What it costs |
| ---- | --------- | ------------- |
| **Unit/** | the plan schema, the config clamps, the JSONL writer, the seeder + query against in-memory SQLite, and `LocalSandbox` against real subprocesses | milliseconds |
| **Integration/** | the orchestrator against three fakes, including both exhaustion paths writing a real reflection file; plus the live planner arm through `openai-php`'s `ClientFake` | milliseconds |
| **E2E/** | a real `php -S` running `src/server.php`, driven by the real SDK client; and `bin/main.php` as a process, with and without a server behind it | ~7 s |

No sleeps and no fixed ports anywhere: the port is asked of the OS (`:0`), readiness is a poll of the
MCP endpoint itself, the poll gives up early if the child has already died, and teardown runs on the
failure path too. The database and session directories are per-run temp dirs, so the suite never
writes into the repository tree.

Live tests carry `#[Group('live')]` and are excluded by default:

```bash
OPENROUTER_API_KEY=sk-or-… php vendor/bin/phpunit --group live --testsuite ch16
```

### Acceptance criteria (§16.7.1)

| # | Criterion | How it's verified |
| - | --------- | ----------------- |
| (a) | Plan steps are typed | `SchemasTest`: every rejection case, including a plan poisoned by one bad step |
| (b) | Code execution is sandboxed, never touching the host working directory | `LocalSandboxTest::commands_run_inside_a_throwaway_directory_…` — and the unhardened parts are pinned too, because they are the lesson |
| (c) | Data access is MCP-mediated | `McpServerTest`: a real server subprocess; a non-UUID and an over-cap limit are refused before SQLite is reached |
| (d) | Iteration cap + token budget enforced | `OrchestratorTest::the_budget_is_checked_at_the_top_…` and `…the_iteration_cap_…` — including that the capped iteration never calls the planner |
| (e) | Exhaustion writes a §6.4 reflection | the same two tests read the JSONL file back and assert its exact contents, with the clock pinned |

## Simplifications vs the TypeScript version

- **The Kubernetes tier is excluded, in every language.** No `KubernetesSandbox` shim, no
  `infra/k8s/` manifests, no `bin/kind` binary, no `tests/e2e/k8s-*`, no `scripts/e2e/`. The Python
  port drew the same line. What that removes is a `kubectl exec` wrapper and the cluster to run it
  against; what it keeps is the seam that makes the swap a constructor change. The TypeScript
  `tests/sandbox.test.ts` exists solely to pin that shim's host-shell-escape fix, so it has no
  counterpart here — `tests/Unit/LocalSandboxTest.php` pins what `LocalSandbox` actually promises
  instead.
- **The MCP session store is file-backed, and this is the one place the "stateless server" story
  needs a footnote.** A fresh `Server` really is built per HTTP request, exactly as the TypeScript
  builds a fresh `McpServer` per request — but `mcp/sdk` implements the Streamable-HTTP spec's
  session rules, so every non-`initialize` request must carry an `Mcp-Session-Id` the server can look
  up. An in-memory store dies with the PHP request and the follow-up `tools/call` would be answered
  `404 Session not found`. `FileSessionStore` in a temp directory is the smallest thing that keeps
  the request-scoped server *and* a working handshake. The TypeScript SDK's
  `sessionIdGenerator: undefined` switch has no equivalent in this SDK version.
- **A schema violation comes back as a JSON-RPC error, not as `isError: true`.** `mcp/sdk` validates
  arguments against the published schema *before* dispatch and answers a violation with `-32602`,
  where `@modelcontextprotocol/sdk` and Python's FastMCP fold that case into `isError`. This port's
  client turns it into an `{"error": …}` trace entry, which is the same thing from the loop's point
  of view. ch12's README argues the case at length; nothing here changes it.
- **`z.string().uuid()` becomes `#[Schema(pattern: …)]`.** A regex rather than a format keyword,
  because format assertion is optional in JSON Schema and a pattern is enforced everywhere. Same
  rejections, same canonical RFC 9562 shape (RFC 9562 obsoletes RFC 4122).
- **A missing key is not an error.** The TypeScript `getApiKey()` throws when `OPENROUTER_API_KEY` is
  unset, so the demo cannot start without one. The house rule here (and in the Python port) is that
  the keyless path is a first-class mode: no key selects `OfflinePlanner`, which returns a fixed
  two-step plan — one MCP call and one sandboxed command — so a keyless run exercises *both* dispatch
  branches rather than none.
- **The reflection's clock is injected.** The TypeScript calls `new Date().toISOString()` inline.
  PSR-20 makes the `at` field an exact assertion instead of a "looks like a date" one.
- **`ok` is derived, not stored.** The TypeScript models the result as a discriminated union
  (`HybridResultOk | HybridResultErr`). PHP has no union of object shapes, so `HybridResult` makes
  `reason === null` the discriminant and hides its constructor behind `completed()` / `exhausted()`.
  The serialised JSON still carries `ok`.
- **The MCP endpoint carries a path.** `http://127.0.0.1:8080/mcp`, where the TypeScript default is a
  bare `http://localhost:8080` — a front controller is reached through a URL, and `/mcp` is the
  convention both the Python port and the SDK's own docs use.
- **The seeder runs on every request, not once at process start.** It is a single `COUNT(*)` once the
  table has rows, and it removes the "did you remember to run the seeder" step that the TypeScript
  needs a separate script for.
- **Thirty small files in `src/` where TypeScript has eight.** PSR-4 is one class per file, so
  every value object, enum and seam gets its own. The files a reader follows from the book — the
  loop, the schema, the sandbox, the tool — are still four files.
- **`docs/` images are not carried over.** All three name TypeScript identifiers or draw the
  Kubernetes tier this port excludes; `docs/PRODUCT.md` describes the same architecture in text.

## Production notes

How this would change at scale, without changing what the example teaches:

- **`LocalSandbox` would be gone.** Not hardened — *gone*, replaced by one container per execution
  with its own network policy, read-only root filesystem and CPU/memory limits. Everything above the
  `AgentSandbox` interface stays exactly as it is, which is the payoff for having the interface.
- **The MCP server would not seed itself, and would not be stateless by accident.** A real deployment
  runs migrations out of band and picks a session store deliberately — `FileSessionStore` behind one
  process, a PSR-16 cache (Redis) behind several. This example's choice is the smallest one that
  works under `php -S`.
- **`query_orders` would be authorised, not merely validated.** A UUID pattern says the string is
  plausible; it says nothing about whether *this* caller may read *that* customer's orders. A real
  server checks the session's tenant before the query and returns the same in-band error shape when
  it fails, so the model gets something it can act on rather than a stack trace.
- **The budget would be measured, not estimated.** `tokensUsed` comes from the provider's usage block
  when there is one and from a `chars / 4` estimate when there is not. That is fine for a demo and
  wrong for a bill; production meters at the gateway.
- **The loop would iterate on results, not just on schema failures.** This orchestrator plans once
  and acts once — the first iteration that executes any step wins. Chapter 4's ReAct loop is the one
  that feeds results back in, and Chapter 14 is the one that watches it doing so.

## Environment variables

All optional; see [`.env.example`](./.env.example) for the full list with defaults.

- `OPENROUTER_API_KEY` — turns the planner live. Absent → the deterministic offline plan.
- `OPENROUTER_MODEL` — default `~google/gemini-flash-latest`.
- `MCP_ENDPOINT` — default `http://127.0.0.1:8080/mcp`. Unreachable is not fatal.
- `TOKEN_BUDGET` / `MAX_ITER` — the two hard caps; defaults 20000 and 5.
- `REFLECTIONS_PATH` — the §6.4 Experience Buffer; default `./reflections.jsonl`.

The defaults are OpenRouter's rolling aliases, which always point to the newest model of a family; the book prints `google/gemini-2.5-flash` and `google/gemini-2.5-pro`, which OpenRouter stopped serving in December 2026. Set the variable to pin a specific model.
- `MCP_DB_DIR` / `MCP_SESSION_DIR` — read by `src/server.php` only.

## License

MIT — see [LICENSE](../../../LICENSE).
