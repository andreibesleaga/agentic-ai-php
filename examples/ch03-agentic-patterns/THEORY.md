# Chapter 3 — Agentic Design Patterns

*Short orientation for the PHP port. Summarised in this repository's own words.*

## The core idea

Reliability comes from the **workflow around the model**, not from the model. Retry on a typed
error, call a tool, critique the draft, stop when the score clears a threshold — each of those is a
small, nameable control-flow shape, and each one is cheap to write by hand. The chapter catalogues
eight of them.

## How it applies to this chapter's example

`patterns-sampler/` runs all eight, one demo each, over the same one-call `Llm` seam:
`Patterns/FiveStepLoop.php`, `Reflection.php`, `ToolUse.php`, `PlanningDag.php`,
`SupervisorTeam.php`, `EvaluatorOptimizer.php`, `DynamicRouting.php`, `HandoffSwarm.php`. Each
prints a numbered trace, so the pattern is visible as a sequence of calls rather than described.

**All three ports deliberately use zero frameworks.** An orchestration library would own the loop,
the retry and the handoff — which is exactly the material the chapter exists to expose. The only
shared machinery is the seam (`Llm`, `MockLlm`, `OpenRouterLlm`, `FallbackLlm`, `LlmFactory`) and a trace printer.

## The three ports side by side

| | TypeScript (original) | Python | PHP (this repo) |
| --- | --- | --- | --- |
| Framework | none — by design | none — by design | none — by design |
| Provider client | `openai` 6.37.0 → OpenRouter | `openai` → OpenRouter | `openai-php/client` → OpenRouter |
| New dependencies | `openai` + `zod` | zero (both are repo-root deps) | zero (`openai-php/client` is a repo-root dep) |
| Structured output | JSON-in-text, `zod` `safeParse` at the boundary | JSON-in-text, `pydantic` at the boundary | JSON-in-text, hand-written per-pattern validators (`Json.php`) |
| Offline mode | `MockLlm`, ordered script queue | `MockLlm`, ordered script queue | `MockLlm`, ordered script queue |
| Clock | wall clock | wall clock | injected — `Clock` / `RealClock` / `FixedClock` |
| Planning-DAG fan-out | `Promise.all` over the ready set | sequential | **sequential** — no cheap in-process concurrency; `curl_multi` deliberately not introduced |
| Files | `src/patterns/01-…08-*.ts` | `src/patterns/p01_…p08_*.py` | `src/Patterns/*.php` (one class each) |

Model tiers are identical in all three (`~google/gemini-flash-latest` / `~anthropic/claude-haiku-latest` / `~google/gemini-pro-latest`,
overridable through `OPENROUTER_MODEL*`). The two real divergences are **validation** (schema
library → hand-written functions, same "typed error fed back to the model on retry" behaviour) and
**DAG concurrency**, which the PHP port reports honestly rather than faking.
