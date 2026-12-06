# patterns-sampler (PHP, Chapter 3 — Agentic Patterns) — Product Design

> Companion document for **Chapter 3 §3.2–§3.4** of *Agentic AI Architectures*, PHP port. The project's `README.md` already carries the pattern → class → scenario table and the run/test instructions; this PRODUCT.md is the unified product view.

## 1. Summary

A PHP port of the TypeScript `ch03-agentic-patterns/patterns-sampler`: eight tiny, single-shot demos, each one plain PHP class over the same one-call `Llm` seam — no framework. Each demo makes one visible LLM call at a time and prints a step-by-step trace: Five-Step Loop, Reflection, Tool Use & ACI, Planning-as-DAG, Supervisor team, Evaluator-Optimizer, Dynamic Routing, and Handoff/Swarm. The `Llm` interface has two implementations — a scripted, deterministic `MockLlm` for offline runs and tests, and `OpenRouterLlm` for live calls against OpenRouter's rolling Gemini and Claude Haiku aliases via the root `openai-php/client` package. Adds zero new dependencies.

## 2. PRD — see README.md

The PRD lives in [`../README.md`](../README.md): the pattern → class → scenario table, use cases per pattern, offline/live run instructions, and the "Simplifications vs the TypeScript version" section. Summary:

- **Audience.** A reader of Chapter 3 wanting to see each pattern run in idiomatic PHP, and a developer wanting a copy-pasteable pattern skeleton.
- **Goals.** One runnable, readable demo per pattern; identical demo code for offline (`MockLlm`) and live (`OpenRouterLlm`) execution; behavior parity with the TypeScript original, documented where it diverges.
- **Non-goals.** A framework or orchestration library (no LangGraph/Agents-SDK/NeuronAI equivalent — the point is plain control flow over one visible LLM call); native tool-calling (structured output is JSON-in-text validated by small hand-written functions instead of a schema library); in-process concurrency (the Planning-DAG pattern runs its ready-set sequentially — PHP has no cheap default event loop, and `curl_multi` is deliberately not introduced).
- **Acceptance criteria.** (a) all 8 demos run to completion offline via `bin/main.php`, no API key; (b) `LlmFactory::make()` transparently switches every demo to live models when `OPENROUTER_API_KEY` is set, with no demo-code changes; (c) offline tests (`phpunit --testsuite ch03`) are fully deterministic (`MockLlm` + `FixedClock`, no wall-clock or network dependence); (d) a bad model response never throws uncaught — it becomes a typed error string fed back to the model on retry.

## 3. SPEC — Functional & Non-Functional

**Functional**

- `src/Llm.php` + `LlmRequest.php` / `LlmResponse.php` — the seam interface and value objects.
- `src/OpenRouterLlm.php` — real calls via `openai-php/client` pointed at OpenRouter.
- `src/MockLlm.php` — ordered script queue, deterministic, zero randomness.
- `src/FallbackLlm.php` — key set but a live call fails: one stderr line, then the demo's script from that call on.
- `src/LlmFactory.php` — env-driven selection (`OPENROUTER_API_KEY` present → live, else mock).
- `src/Clock.php` / `RealClock.php` / `FixedClock.php` — injectable clock (no wall-clock in pattern logic or tests).
- `src/TraceLine.php` / `Tracer.php` — the numbered, aligned trace printer.
- `src/Patterns/*.php` — eight pattern classes (`FiveStepLoop.php` … `HandoffSwarm.php`).
- `bin/main.php` — CLI entry point: runs all 8 demos in order, or one by number.

**Non-functional**

- PHP, no framework; tests via `phpunit --testsuite ch03` from the repo root.
- Zero new dependencies — reuses the root `openai-php/client` package (same pattern as ch14's vendoring convention).
- Offline determinism is a hard requirement: `MockLlm` is a plain ordered queue, and `FixedClock` replaces wall-clock time in every test — no wall-clock or network dependence in any assertion.

**Out-of-scope**

- Native tool-calling APIs, in-process concurrency for the DAG pattern, and any orchestration framework.

## 4. User Stories

1. *As a reader of Chapter 3, I want to run each pattern in PHP and see its trace so that the abstract pattern description becomes a concrete, inspectable control flow.*
   - Given `php examples/ch03-agentic-patterns/patterns-sampler/bin/main.php` from the repo root, when the process runs, then all 8 demos execute in order and each prints a numbered, aligned trace ending in a one-line summary.

2. *As a developer evaluating Evaluator-Optimizer, I want to see the generator and evaluator disagree and converge so that I understand the oscillation guard and best-draft fallback.*
   - Given `bin/main.php 06`, when the mock script runs scores 60 → 78 → 90, then the pattern accepts the round-3 draft once its score crosses `THRESHOLD = 85` and reports the round and score.

3. *As a developer with an OpenRouter key, I want the identical demo code to run against real models so that I can validate pattern behavior beyond the scripted mock.*
   - Given `.env` sets `OPENROUTER_API_KEY`, when any demo runs, then `LlmFactory::make()` returns `OpenRouterLlm` (behind `FallbackLlm`) instead of `MockLlm` with no changes to any pattern class, and `bin/main.php` prints `LIVE via OpenRouter` instead of `offline MockLlm`.

4. *As a test author, I want offline tests to be deterministic so that CI never flakes on network or timing.*
   - Given `php vendor/bin/phpunit --testsuite ch03` from the repo root, when the suite runs, then every assertion is driven by `MockLlm`'s ordered script and `FixedClock` — no network call, no wall-clock read — in `LlmTest.php` or `PatternsTest.php`; `tests/E2E/SmokeTest.php` is tagged `#[Group('live')]` and excluded by `phpunit.xml`'s default group exclusion.

## 5. Architecture

Identical shape to the TypeScript original — same `Llm` seam, same eight patterns, same CLI-entry → pattern-class → seam layering; only file names and language idiom differ.

**Context.**

![Context](context.png)

**Runtime — representative pattern run (06 Evaluator-Optimizer).**

![Runtime](runtime.png)

**Components.**

![Components](components.png)

## 6. Implementation Map

| Chapter primitive (§) | Implementation |
|------------------------|-----------------|
| Five-Step Loop (§3.2.1) | `src/Patterns/FiveStepLoop.php` — scan → think → act → learn corridor-cleaning loop |
| Reflection (§3.3.1) | `src/Patterns/Reflection.php` — generator + critic rubric loop, best-of-N fallback |
| Tool Use & ACI (§3.3.2) | `src/Patterns/ToolUse.php` — invalid tool call → typed error → retry |
| Planning / plan-as-DAG (§3.3.3) | `src/Patterns/PlanningDag.php` — sequential ready-set scheduling, storm-triggered replan |
| Multi-Agent supervisor (§3.3.4) | `src/Patterns/SupervisorTeam.php` — researcher → writer → editor delegation |
| Evaluator-Optimizer (§3.4.1) | `src/Patterns/EvaluatorOptimizer.php` — separate generator/evaluator tiers, threshold + oscillation guard |
| Dynamic Routing (§3.4.2) | `src/Patterns/DynamicRouting.php` — cheap classifier routes to small/mid/frontier tiers |
| Handoff / Swarm (§3.4.3) | `src/Patterns/HandoffSwarm.php` — sales → tech → billing chain, ping-pong guard |
| The Llm seam (§3.1 design note) | `src/Llm.php`, `LlmRequest.php`, `LlmResponse.php`, `OpenRouterLlm.php`, `MockLlm.php`, `FallbackLlm.php`, `LlmFactory.php` |
| Trace + clock | `src/TraceLine.php`, `Tracer.php`, `Clock.php`, `RealClock.php`, `FixedClock.php` |
| CLI entry point | `bin/main.php` |
| Acceptance harness | `tests/LlmTest.php` (seam), `tests/FallbackLlmTest.php` (failed live call), `tests/PatternsTest.php` (per-pattern invariant), `tests/E2E/CliTest.php` (CLI keyless and with failing calls), `tests/E2E/SmokeTest.php` (opt-in live, `#[Group('live')]`) |

## 7. Summary

This port carries the same eight-pattern, one-seam shape as the TypeScript original into plain PHP: structured output is validated by small hand-written functions instead of a schema library, and the Planning-DAG pattern's ready-set runs sequentially rather than concurrently (PHP has no cheap default event loop) — the scheduling logic itself is unchanged. The Handoff/Swarm pattern was implemented from the shared behavioral spec and diverges from the TypeScript version in three documented, deliberate ways (turn count, guard mechanism, hop cap) — see the README's "Simplifications" section for the full list.

## 8. References

- Manuscript: Ch3 §3.2 (Five-Step Loop), §3.3 (Reflection, Tool Use & ACI, Planning, Multi-Agent), §3.4 (Evaluator-Optimizer, Dynamic Routing, Handoff/Swarm).
- Code: `src/{Llm,LlmRequest,LlmResponse,OpenRouterLlm,MockLlm,FallbackLlm,LlmFactory,Clock,RealClock,FixedClock,TraceLine,Tracer}.php`; `src/Patterns/*.php`; `bin/main.php`; `tests/`.
- External: `openai-php/client` (repo root), OpenRouter gateway (`~google/gemini-flash-latest`, `~anthropic/claude-haiku-latest`, `~google/gemini-pro-latest`).
- Cross-chapter: Ch11 (A2A is the cross-org version of Handoff/Swarm), Ch12 (MCP standardises the ACI boundary Tool Use previews); the TypeScript original at `agentic-ai-architectures/examples/ch03-agentic-patterns/patterns-sampler` is the reference implementation this port mirrors.
