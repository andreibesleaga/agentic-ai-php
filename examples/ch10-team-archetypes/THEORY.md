# Chapter 10 — Team Archetypes

*Short orientation for the PHP port. Summarised in this repository's own words.*

## The core idea

There is no best multi-agent topology — only a topology that fits the workload. A supervisor is
easy to debug and is also the bottleneck; a vote is robust and costs roughly three times as much; a
round-robin dispatcher is the cheapest coordination there is and buys no specialisation; a
blackboard finds the right agent by itself and is hard to make stop. The chapter's move is to stop
asserting those trade-offs and **measure** them.

## How it applies to this chapter's example

`archetype-arena/` runs all four archetypes — `Archetypes/Hierarchical.php`, `Consensus.php`,
`RoundRobin.php`, `Blackboard.php` — over one shared four-ticket workload (`src/Tickets.php`, built
so no archetype dominates), each with a fresh `MetricsCollector`. `src/Compare.php` prints the
comparison table: wall ms, LLM calls, coordination calls, tokens, tickets resolved. Every archetype
is built from the same one primitive, `Agent::ask()`; the only thing that differs between them is
the control flow wired around it.

**All three ports use zero frameworks here too.** The four topologies *are* the coordination logic;
a framework would own it and there would be nothing left to compare.

## The three ports side by side

| | TypeScript (original) | Python | PHP (this repo) |
| --- | --- | --- | --- |
| Framework | none — by design | none — by design | none — by design |
| Provider client | `openai` 6.37.0 → OpenRouter | `openai` → OpenRouter | `openai-php/client` → OpenRouter |
| New dependencies | `openai` + `zod` | zero (repo-root deps) | zero (repo-root dep) |
| Structured output | JSON-in-text, `zod` at the boundary | JSON-in-text, `pydantic` at the boundary | JSON-in-text, hand-written (`TicketResolution::fromArray()` + per-archetype validators) |
| Bad-parse behaviour | typed error fed back, retry once | identical | identical (`Agent::ask()`) |
| Execution model | `async` | `asyncio` | synchronous |
| Round-robin fan-out | `Promise.all` | `asyncio.gather` | **sequential** |
| Consensus fan-out | sequential `await` loop | `asyncio.gather` | **sequential** |
| Clock | wall clock | wall clock | injected (`Clock` / `FixedClock`) |
| Offline mode | `MockLlm` script queue | `MockLlm` script queue | `MockLlm` script queue |
| Metrics | `metrics.ts` | `metrics.py` | `MetricsCollector.php` — tags each call coordination vs resolution |

The only substantive divergence is **concurrency**. PHP has no cheap in-process parallelism and
`curl_multi` is deliberately not introduced, so both fan-outs run sequentially; the `wall ms` column
reports that honestly instead of pretending otherwise. The vote-tally, rotation, bidding and
classify-then-QA logic — the part the chapter is actually about — is unchanged. Python fans out both
consensus and round-robin with `asyncio.gather`, which is *more* concurrent than the TypeScript
original, where only round-robin uses `Promise.all`.
