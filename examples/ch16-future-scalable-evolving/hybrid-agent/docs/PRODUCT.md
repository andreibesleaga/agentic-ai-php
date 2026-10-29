# Hybrid Agent — Product Design (PHP port)

> Companion to **Chapter 16 §16.7**. The chapter itself carries the PRD; this document is the
> product view of *this port*, written in the repository's own words.

## 1. Summary

The simplest complete hybrid agentic architecture: a **cloud model** for reasoning, a **sandbox** for
code the model wrote, and a **localized MCP server** for data the model must not read directly. The
orchestrator is small on purpose — the interesting part is not its size but the fact that it has two
dispatch branches and knows which one it is on.

Everything the loop touches arrives through one context object, so the whole example runs offline,
deterministically, with no key and no server.

## 2. Requirements

**Goals.**

- Cloud reasoning, isolated execution and localized data access composed in one loop.
- A hard **iteration cap** and a hard **token budget**, both enforced by the loop itself.
- A **reflection** appended to the §6.4 Experience Buffer whenever either cap is reached.
- Every LLM response validated at a schema boundary before anything acts on it.

**Non-goals.**

- Multi-agent meshes (Ch 9), observability backends (Ch 14), a compliance proxy in front (Ch 15).
- Kubernetes. The `KubernetesSandbox` shim, the `kind` tooling and the cluster e2e tier are excluded
  from both the Python and PHP ports; the *seam* that makes them a drop-in remains.

**Acceptance criteria** (§16.7.1, verified in the README's table).

| # | Criterion |
| - | --------- |
| (a) | Plan steps are typed and validated before dispatch |
| (b) | Code execution happens in a sandbox, not in the host working directory |
| (c) | Data access is MCP-mediated, with server-side argument validation |
| (d) | Iteration cap and token budget are enforced |
| (e) | Exhaustion writes a reflection to the Experience Buffer |

## 3. Specification

**Functional.**

- `HybridOrchestrator::run(string $goal, HybridContext $ctx): HybridResult` — the §16.7.4 skeleton.
- `Plan` / `Step` / `StepKind` — `Step` is `{kind: tool|exec, tool?, args?, command?}`; `Plan` is a
  non-empty list of them. `Plan::safeParse()` returns a value or `null`, never throws.
- `Planner` — `propose(goal, prior): PlanProposal`. Three arms: no key → deterministic plan; key →
  OpenRouter in JSON-object mode; key **and the call throws** → the same deterministic plan.
- `AgentSandbox::exec(string): SandboxExecResult` — a non-zero exit is a value, not an exception.
- `McpToolCaller::callTool(name, args): array` — a transport failure is `{"error": …}`, not an
  exception, so an unreachable server is visible in the trace rather than fatal.
- `OrdersCapabilities::queryOrders()` — the `#[McpTool]`; `customerId` must match the RFC 4122
  pattern and `limit` must be 1…50, both enforced by the SDK before the body runs.
- `ReflectionWriter::write(goal, result): Reflection` — one append-only JSONL line, clock injected.

**Non-functional.**

- PHP 8.3, strict types, PHPStan level 9, PHPMD complexity limits, PSR-12.
- Default test runs are **keyless and offline**; live tests carry `#[Group('live')]`.
- No wall-clock or random dependence in logic or assertions. Server tests use ephemeral ports and
  readiness polling.
- The SQLite seed is a pure function of the row index, so the database is byte-identical everywhere.

**Out of scope.**

- Multi-region deployment, autoscaling, warm pools, and the gVisor RuntimeClass discussion — those
  live in the chapter text, not in a laptop-runnable example.

## 4. User stories

1. *As an agent author, I want code execution to be isolated, so an LLM-generated `rm -rf` cannot
   reach my host.* — Given `{"kind":"exec"}`, the command runs through `AgentSandbox`. **This port
   ships only the local implementation, which does not deliver that guarantee** — it is in the book
   as the counter-example. The story is satisfied by the *interface*, and by a pod-per-execution
   implementation behind it in production.
2. *As an agent author, I want data access mediated by MCP, so the cloud model never reads my
   database directly.* — Given `{"kind":"tool","tool":"query_orders"}`, the server validates the
   arguments, runs one parameterised read, and returns three projected columns. The model never sees
   `customer_id` or `created_at`, and never sees a connection string.
3. *As a finance lead, I want caps, so a runaway agent cannot burn an unbounded budget.* — Given
   `TOKEN_BUDGET` and `MAX_ITER`, the loop stops at whichever is reached first and says which.
4. *As the next engineer on this code, I want to know why a run failed.* — Every exhaustion appends
   a timestamped JSONL record carrying the goal, the reason, the iteration count and the full trace.
5. *As someone with no API key and no cluster, I want to run it anyway.* — `bin/main.php` exits 0
   with nothing configured and no server listening.

## 5. Architecture

```
                    ┌─────────────────────────────────────────┐
   goal ───────────▶│           HybridOrchestrator            │
                    │  budget guard → propose → safeParse →   │
                    │  dispatch → (repeat | done | exhausted)  │
                    └───┬───────────────┬──────────────────┬──┘
                        │               │                  │
              propose() │      exec()   │       callTool() │
                        ▼               ▼                  ▼
                 ┌────────────┐  ┌─────────────┐  ┌──────────────────┐
                 │  Planner   │  │AgentSandbox │  │  McpToolCaller   │
                 ├────────────┤  ├─────────────┤  ├──────────────────┤
                 │ Offline    │  │ LocalSandbox│  │ HttpMcpClient    │
                 │ OpenRouter │  │ (unhardened)│  │ (mcp/sdk client) │
                 └────────────┘  └─────────────┘  └────────┬─────────┘
                        │                                   │ Streamable HTTP
                        ▼                                   ▼
                 OpenRouter API                    ┌──────────────────┐
                 (only with a key)                 │ php -S front     │
                                                   │ controller       │
                                                   │  └ query_orders  │
                                                   │      └ PDO SQLite│
                                                   └──────────────────┘

   exhausted ──▶ ReflectionWriter ──▶ reflections.jsonl   (§6.4 Experience Buffer)
```

Three seams, three test doubles, one loop that cannot tell the difference. The MCP server is a
separate **process** even in the test suite, because "it works in-process" would not prove the thing
the chapter claims.

## 6. Implementation map

| Chapter primitive (§) | PHP implementation |
| --------------------- | ------------------ |
| Hybrid composition (§16.7) | `HybridOrchestrator` + `HybridContext` |
| Typed plan schema (§16.7.4) | `Plan`, `Step`, `StepKind` — hand-written; the boundary *is* the lesson |
| Sandboxed execution (§16.7.5) | `AgentSandbox` + `LocalSandbox` (`proc_open`, cwd jail, timeout) |
| Localized MCP server (§16.7.7) | `OrdersCapabilities` + `OrdersServerFactory` + `src/server.php` |
| SQLite seed | `OrdersSeeder` — 50 rows, 3 customers, fixed 2026-01-01 base date |
| Reflection on exhaustion (§16.4 / §6.4) | `Reflection` + `ReflectionWriter`, PSR-20 clock |
| Caps (§16.7.1 c) | `RunLimits`, enforced at the top of each iteration |
| Offline-fallback seam (§7.1) | `Planner` / `OfflinePlanner` / `OpenRouterPlanner` / `PlannerFactory` |

## 7. Risks and decisions

| Risk | Decision |
| ---- | -------- |
| `mcp/sdk` is pre-1.0 with breaking renames between releases | pinned to exactly `0.7.1` in the root `composer.json`; the API surface used here is exercised by a real subprocess test, not mocked |
| A reader copies `LocalSandbox` into production | warned in the class docblock, the README, and this document; the unhardened behaviour is pinned by a test so nobody quietly "fixes" it either |
| The front controller rebuilds the server per request | measured cost is one directory scan and one `COUNT(*)`; correctness — a stateless server — is worth more than the microseconds at this scale |
| Session state must survive between requests | `FileSessionStore` in a temp directory; a PSR-16 store is a one-line change for multi-process deployments |
| A live model returns prose instead of JSON | treated as a *model* failure, not a provider failure: the loop rejects it at the schema boundary and retries, and only real call failures fall back |

## 8. References

- Manuscript: Ch 16 §16.7 (hands-on), §16.7.1 (PRD), §16.7.4 (orchestrator), §16.7.7 (MCP server).
- TypeScript original: `agentic-ai-architectures/examples/ch16-future-scalable-evolving/hybrid-agent`.
- Python port: `agentic-ai-python/examples/ch16-future-scalable-evolving/hybrid-agent`.
- Cross-chapter: Ch 4 (the loop), Ch 6 (the Experience Buffer), Ch 12 (MCP), Ch 14 (observability),
  Ch 15 (the compliance proxy), Ch 9 (distributing this across a mesh).
