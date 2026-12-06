# archetype-arena — Product Design

> Companion document for **Chapter 10 §10.4/§10.5** of *Agentic AI Architectures* — PHP port of the TypeScript `ch10-team-archetypes/archetype-arena` sampler (`agentic-ai-architectures/examples/ch10-team-archetypes/archetype-arena/`). The project's `README.md` already carries the archetype-by-archetype breakdown and the run/test instructions; this PRODUCT.md is the unified product view.

## 1. Summary

Four canonical multi-agent team topologies — **hierarchical** (boss-worker), **consensus** (voting), **round-robin** (dispatcher), **blackboard** (peer-to-peer swarm) — run over the *same* four-ticket support-triage batch, each wrapped in a fresh `MetricsCollector`, so §10.4's central claim ("no archetype dominates") becomes a metrics table you can read across instead of a slide you take on faith. Every archetype is built from one primitive, `Agent::make(role, systemPrompt, llm)->ask()` — a single LLM call, JSON parsed and validated by hand-written validators at the boundary (`TicketResolution::fromArray()` and small per-archetype validators, standing in for zod), with one typed-error-fed-back retry. Offline by default (`MockLlm`, a deterministic scripted queue, no API key); the same code path swaps to `OpenRouterLlm` (the root `openai-php/client` package pointed at OpenRouter, `~google/gemini-flash-latest`) when `OPENROUTER_API_KEY` is set. Zero new dependencies — the LLM seam is a self-contained vendored copy, same convention as the rest of this repo's cross-chapter vendoring (ch07's copy of the ch06 experience buffer).

## 2. PRD — see README.md

The archetype table, the shared workload rationale, and the run/test instructions live in [`../README.md`](../README.md). Summary:

- **Audience.** A reader of Chapter 10 comparing team topologies hands-on; the production target is any PHP service picking a coordination pattern for an LLM-backed ticket triage workload.
- **Goals.** Run the same four support tickets through all four archetypes; make each archetype's coordination-vs-resolution cost visible in one metrics table; keep the whole thing offline-deterministic by default; stay a faithful PHP port of the TypeScript original, with deviations named honestly (sequential fan-out, manual validators).
- **Non-goals.** Multi-trial statistical averaging, a strictly-sequential workload, and an LLM-as-judge quality pass — all named as the extension path to the full §10.5 protocol, not built here. In-process concurrency (no event loop, no `curl_multi`) is also deliberately out of scope.
- **Acceptance criteria.** (a) all four archetypes resolve all four tickets offline against `MockLlm`; (b) the metrics table reports wall ms / LLM calls / coordination calls / tokens / tickets resolved per archetype; (c) `phpunit --testsuite ch10` passes without an API key via `MockLlm` + `FixedClock`; (d) the same `run($llm, $tickets, $metrics)` call shape works unmodified against a live `OpenRouterLlm`.

## 3. SPEC — Functional & Non-Functional

**Functional**

- `src/Agent.php` — `Agent::make(role, systemPrompt, llm)->ask()`: one LLM call, JSON parse + caller-supplied validator, retry-once with the typed error fed back.
- `src/Llm.php` + `LlmRequest`/`LlmResponse`/`Usage`/`LlmFactory` — the LLM seam: `MockLlm` (ordered script queue), `OpenRouterLlm` (`openai-php/client` against OpenRouter), `FallbackLlm` (a failed live call continues from the script), `LlmFactory` selection point.
- `src/Archetypes/Hierarchical.php` — supervisor classifies → delegates to specialist → drafts → supervisor QA.
- `src/Archetypes/Consensus.php` — three generalists propose independently (sequential fan-out) → majority vote on category → moderator breaks a 3-way tie.
- `src/Archetypes/RoundRobin.php` — LLM-free deterministic dispatch (`ticket i → worker i mod N`) → workers resolve sequentially.
- `src/Archetypes/Blackboard.php` — shared board; each round every specialist bids `{ticketId, confidence}`; highest confident bid claims + resolves; `maxRounds = 6` hard stop.
- `src/Metrics.php` / `src/MetricsCollector.php` — wall ms (injected `Clock`), LLM calls, coordination calls, prompt/completion tokens, distinct tickets resolved.
- `src/Tickets.php` / `src/Ticket.php` / `src/TicketResolution.php` — the shared four-ticket fixture (`T1`..`T4`) + the resolution contract every archetype must produce.
- `src/Compare.php` — runs all four archetypes over the same batch, renders the metrics table + a closing note mapping rows back to §10.4.
- `bin/main.php` — CLI entry: `compare` (default) or a single archetype with a readable step trace.
- `src/Clock.php` / `SystemClock.php` / `FixedClock.php` — the only source of "now"; production uses `SystemClock`, tests inject `FixedClock`.

**Non-functional**

- PHP, strict types (`declare(strict_types=1)`); tests via `phpunit --testsuite ch10`.
- Manual validators instead of a schema library (`TicketResolution::fromArray()` + per-archetype validators) — same "typed error fed back to the model on retry" behavior as the TS zod / Python pydantic originals, per this repo's documented zod → manual-validator substitution.
- Sequential, not parallel, fan-out: PHP has no cheap in-process concurrency (no event loop by default; `curl_multi` deliberately not introduced), so consensus's three proposers and round-robin's three workers run sequentially — the vote-tally/rotation logic is byte-for-byte the same lesson, only wall-clock concurrency drops, and the metrics table's `wall ms` column reports that honestly.
- No framework (no LangGraph / Agents-SDK / NeuronAI equivalent) — the four archetypes are plain control flow over one visible LLM call, matching the TS/Python originals' whole point.

**Out-of-scope**

- Multi-trial averaging, a strictly-sequential workload, and an LLM-as-judge quality pass (§10.5 extensions — see README "The metrics table" closing note).

## 4. User Stories

1. *As a Chapter 10 reader, I want to see all four team archetypes run over one identical workload so that "no archetype dominates" is something I can verify, not just read.*
   - Given the same four tickets (`T1`..`T4`), when `compare` runs, each archetype produces a full resolution set and its own row in the metrics table.

2. *As an engineer choosing a coordination pattern, I want the coordination-vs-resolution cost split visible so that I can see what "supervisor bottleneck" or "3x token cost" actually costs in calls and tokens.*
   - Given `MetricsCollector::record()` tags every call as `KIND_COORD` or resolve, when a run finishes, coordination calls and resolution calls (`llmCalls - coordCalls`) are both in the snapshot.

3. *As a test author, I want every archetype fully exercisable offline so that CI never depends on a live model or the wall clock.*
   - Given `MockLlm` is a deterministic ordered script and tests inject `FixedClock`, when `php vendor/bin/phpunit --testsuite ch10` runs, all archetype/compare/metrics assertions pass with zero network calls and zero wall-clock dependence.

4. *As a developer extending this to a live run, I want the exact same code path to work against a real model so that "offline vs live" is a config flip, not a rewrite.*
   - Given `OPENROUTER_API_KEY` is set (in the environment or this project's `.env`), when `LlmFactory` builds the LLM, it returns an `OpenRouterLlm` (behind `FallbackLlm`) instead of a `MockLlm` and every archetype's `run()` call shape is unchanged; `bin/main.php` prints `LIVE (OpenRouter)` instead of `offline (MockLlm)`.

## 5. Architecture

Identical topology to the TypeScript original (this is a faithful port, sequential fan-out aside) — see the shared diagrams:

**Context.**

![Context](context.png)

**Runtime — one compare run.**

![Runtime](runtime.png)

**Components.**

![Components](components.png)

## 6. Implementation Map

| Chapter primitive (§) | Implementation |
|------------------------|-----------------|
| The agent primitive (single call + parse + retry-once) | `src/Agent.php` — `Agent::make()->ask()` |
| The LLM seam / offline-live swap | `src/Llm.php`, `LlmRequest.php`, `LlmResponse.php`, `Usage.php`, `MockLlm.php`, `OpenRouterLlm.php`, `FallbackLlm.php`, `LlmFactory.php` |
| Hierarchical / Boss-Worker (§10.1 row 1) | `src/Archetypes/Hierarchical.php` |
| Consensus / Voting (§10.1 row 2) | `src/Archetypes/Consensus.php` |
| Round-Robin / Dispatcher (§10.1 row 3) | `src/Archetypes/RoundRobin.php` |
| Peer-to-Peer / Blackboard (§10.1 row 4) | `src/Archetypes/Blackboard.php` |
| Metrics capture (§10.5 "metrics to capture per trial") | `src/Metrics.php`, `src/MetricsCollector.php` |
| The shared workload + output contract | `src/Tickets.php`, `src/Ticket.php`, `src/TicketResolution.php`, `src/Resolution.php` |
| Injectable clock | `src/Clock.php`, `src/SystemClock.php`, `src/FixedClock.php` |
| The §10.5 comparison protocol substrate | `src/Compare.php` |
| CLI entry / trace | `bin/main.php`, `src/Trace.php` |
| Acceptance harness | `tests/{ArchetypesTest,CompareTest,FallbackLlmTest,LlmTest,MetricsTest}.php`, `tests/E2E/{CliTest,SmokeTest}.php` |

## 7. Summary

This project is the **PHP runnable comparison substrate** for §10.4–§10.5 — a faithful port of the TypeScript original with the same four independent archetype modules sharing one agent primitive, one LLM seam, and one metrics contract, so the trade-offs Chapter 10 names in prose (supervisor bottleneck, 3x consensus cost, zero-coordination dispatch, bidding chatter) fall directly out of a table instead of being asserted. The one honest deviation is fan-out concurrency: PHP has no cheap in-process concurrency, so consensus and round-robin run their fan-out sequentially and the `wall ms` column reports that truthfully rather than hiding it. It is deliberately a single-trial substrate: the README's closing note names the exact three extensions (N-trial averaging, a sequential workload, an LLM-as-judge pass) that turn it into the full §10.5 empirical protocol.

## 8. References

- Manuscript: Ch10 §10.1 (the four archetypes), §10.4 (no archetype dominates), §10.5 (empirical comparison protocol).
- Code: `src/{Agent,ArchetypeResult,AskResult,Clock,Compare,FallbackLlm,FixedClock,Llm,LlmFactory,LlmRequest,LlmResponse,Metrics,MetricsCollector,Models,MockLlm,OpenRouterLlm,Resolution,SystemClock,Ticket,TicketResolution,Tickets,Trace,Usage}.php`; `src/Archetypes/{Hierarchical,Consensus,RoundRobin,Blackboard}.php`; `tests/`.
- External: `openai-php/client` (OpenRouter's OpenAI-compatible API), root `vendor/` (no new dependencies).
- Original: `agentic-ai-architectures/examples/ch10-team-archetypes/archetype-arena` (TypeScript).
- Sibling port: Python replica at `agentic-ai-python/examples/ch10-team-archetypes/archetype-arena`.
