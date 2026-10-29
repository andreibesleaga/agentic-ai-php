# Research Loop (PHP) — Product Design

> Companion document for **Chapter 4 §4.8** of *Agentic AI Architectures: Multi-Agent System Patterns
> with TypeScript*. This is the PHP replica; the TypeScript original's own `docs/PRODUCT.md` lives at
> `agentic-ai-architectures/examples/ch04-agentic-shift/research-loop/docs/PRODUCT.md`.

## 1. Summary

A minimal autonomous ReAct loop — Think → Act → Observe — built on the Anthropic Messages API with
file-based checkpointing. It demonstrates the **agentic shift** itself: a fixed classical pipeline
replaced by a model-driven loop that decides when to call tools, when to stop, and how to recover
after a crash. About 460 lines of PHP (about 280 without comments and blank lines) across
`Loop.php` (~140), `WebSearchTool.php`, `Checkpoint*.php`, plus a thin `Anthropic/` adapter over the
official `anthropic-ai/sdk`.

## 2. PRD — Product Requirements

- **Audience.** A PHP developer who has made single-turn LLM calls and wants the smallest honest
  example of a multi-step research loop — including what the wire protocol actually looks like.
- **Problem.** A single-shot `messages.create()` cannot iterate: it cannot search, observe and
  continue. Classical scripts cannot reason about when to stop.
- **Goals.** (a) a strict ReAct loop with an iteration ceiling; (b) one typed tool (`web_search`)
  validated at the ACI boundary; (c) a durable checkpoint after every super-step; (d) deterministic
  re-entry if interrupted; (e) a final text answer; (f) the whole thing runnable with no API key.
- **Non-goals.** Multiple tools; multi-agent teams; vector retrieval; retries/backoff; production
  observability — all deferred to later chapters.
- **Acceptance criteria.** (a) the loop is bounded by `MAX_ITER = 6`; (b) a checkpoint round-trip
  (write → kill → resume) returns the cached answer when the assistant turn was already terminal, and
  makes **zero** model calls; (c) tool input is validated before `search()` runs; (d) the loop returns
  best-effort text at the ceiling instead of crashing; (e) `bin/main.php` exits 0 with every provider
  key unset.

## 3. SPEC — Functional & Non-Functional

**Functional**

- `Loop::run(string $threadId, string $userGoal, LoopConfig $config): string` — the entry point.
- Checkpoint format: `{"threadId": …, "messages": [...], "iter": n}`, JSON, one file per thread —
  byte-compatible with the TypeScript and Python ports, so a checkpoint written by any of the three
  can be read by the others.
- Tool definition: `WebSearchTool::definition()`; contract: `WebSearchInput` (query ≥ 3 characters).
- LLM seam: `MessagesClient::create(MessageRequest): MessageResponse`, with `AnthropicClient`,
  `OfflineClient`, `SafeClient` and `ScriptedClient` behind it.

**Non-functional**

- `declare(strict_types=1)` everywhere; PHPStan level 9; PHPMD complexity limits; PSR-12.
- No network at test time — the SDK is constructed with an injected PSR-18 transport backed by a
  Guzzle `MockHandler` (and `maxRetries: 0`); live tests are `@group live` and excluded by default.
- Determinism: PSR-20 `ClockInterface` injected into the trace; simulated tool latency is a
  constructor argument that tests set to zero, so the suite never sleeps; temp directories are named
  from the test's identity, never from `uniqid()`/`rand()`.
- Deterministic re-entry: replaying the same checkpoint produces the same return value when the
  assistant turn was terminal.

**Out-of-scope**

- Concurrent loops on one thread; distributed checkpointing; LLM-graded answer evaluation.

## 4. User Stories

1. *As a developer, I want a one-class ReAct loop so that I can read the agentic shift end-to-end in
   one pass.*
   Given a goal and a fresh thread id, `Loop::run()` iterates ≤ 6 times, calls `web_search` zero or
   more times, and returns text.

2. *As a developer, I want durable checkpointing so that a crashed run resumes without losing work.*
   Given a checkpoint with a terminal assistant turn, re-invoking `run()` with the same thread id
   returns the cached text and the model is never called (`ScriptedClient` with an empty script
   proves it — any call would throw).

3. *As a developer, I want tool inputs validated at the ACI boundary so malformed model output never
   reaches my code.*
   Given a `tool_use` block with `{"query": "ab"}`, `InvalidToolInputException` is raised before
   `search()` runs.

4. *As a developer, I want an iteration ceiling so a runaway loop cannot burn unbounded tokens.*
   After `MAX_ITER` super-steps the loop sends one final tool-less prompt and returns its text.

5. *As a reader without an API key, I want the example to run anyway.*
   With `ANTHROPIC_API_KEY` unset the loop runs the deterministic offline trace and exits 0; with a
   key set but the call failing, it degrades to the same trace rather than crashing.

## 5. Architecture

Context, runtime and component diagrams are shared with the TypeScript original — the architecture is
unchanged by the port; only the stack labels differ (PHP 8.3 + `anthropic-ai/sdk` in place of
Node + `@anthropic-ai/sdk` — both official clients for the same API). See
`agentic-ai-architectures/examples/ch04-agentic-shift/research-loop/docs/` for
`context.png`, `runtime.png` and `components.png`.

The PHP-specific shape:

```
bin/main.php  (the edge: env, clock, filesystem, wiring)
   │
   ├── ClientFactory ──> MessagesClient ──┬── AnthropicClient ──> Guzzle ──> api.anthropic.com
   │                                      ├── SafeClient ──────> (real, else OfflineClient)
   │                                      ├── OfflineClient
   │                                      └── ScriptedClient      (tests)
   ├── CheckpointStore ──> Checkpoint     (JSON, one file per thread)
   ├── WebSearchTool ────> WebSearchInput (the ACI boundary)
   └── ConsoleTrace ─────> ClockInterface (PSR-20)
        │
        └── Loop  (pure control flow: no env, no clock, no filesystem)
```

## 6. Implementation Map

| Chapter primitive (§) | Implementation |
|------------------------|-----------------|
| ReAct loop (§4.4) | `Loop::run()` / `Loop::react()` |
| Tool / ACI boundary (§3.3.2) | `WebSearchTool::definition()` + `validate()` → `WebSearchInput` |
| State checkpointing (§4.6) | `CheckpointStore::load()` / `save()`, `Checkpoint::cachedAnswer()` |
| Iteration ceiling | `LoopConfig::MAX_ITER = 6` + `Loop::bestEffort()` |
| Test-time injectability | `MessagesClient` + `ScriptedClient` (replaces the TS `_setClient()` hook) |
| Boundary validation (level 9) | `ContentBlocks` — the one place `mixed` becomes typed |
| Offline-fallback invariant | `ClientFactory` + `OfflineClient` + `SafeClient` |

## 7. Summary

This project is intentionally the **smallest honest agent loop** in the book. Everything bigger —
multi-agent teams (Ch 8/9), verifier agents (Ch 14), validation gates (Ch 7), governance proxies
(Ch 15) — composes around exactly this shape: a model loop with typed tools and a durable checkpoint.
Chapter 7's `validation-reasoning-loop` is the immediate next step, wrapping each turn with a
System-2 validator and a reflection-augmented buffer write.

For the PHP port specifically, the second artifact of record is the **client seam pattern**: an
interface at the I/O boundary, a thin real adapter over an injected SDK client, a deterministic
offline twin, a fallback decorator, and a scripted fake for tests. Chapters 5, 13, 14 and 17 reuse
that shape verbatim with a different provider.

## 8. References

- Manuscript: Ch4 §4.4 (Loop Pattern), §4.5 (Evaluator-Optimizer), §4.6 (State Checkpointing),
  §4.8 (this hands-on listing).
- Code: `src/Loop.php`, `src/CheckpointStore.php`, `src/WebSearchTool.php`, `src/Anthropic/`,
  `bin/main.php`; tests under `tests/`.
- External: Anthropic Messages API (`POST /v1/messages`, `anthropic-version: 2023-06-01`); Guzzle.
- Cross-chapter: Ch6 §6.4 (failure-as-catalyst memory), Ch7 §7.11 (validated wrapper),
  Ch14 §14.9 (observability + budget).
