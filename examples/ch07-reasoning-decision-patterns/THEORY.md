# Chapter 7 — Reasoning and Decision Patterns

*Short orientation for the PHP port. Summarised in this repository's own words.*

## The core idea

Fast, associative plan generation (System 1) is not trustworthy on its own. Put deliberate checks in
front of it (System 2) and nothing the model proposes touches a tool until it has cleared them. The
flow is **propose → validate → score → execute → reflect**: a schema gate, then symbolic
constraints, then a numeric quality score, then execution — and every rejection that ends the run
becomes a durable memory rather than being thrown away.

## How it applies to this chapter's example

`validation-reasoning-loop/` implements exactly that. `src/ReasoningLoop.php` holds the flow;
`src/PlanGate.php` runs the three gates in order — `PlanParser` (schema), `PlanValidator`
(missing-evidence / redundant-tool-call / mutual-exclusion-violated) and `PlanScorer`
(required-tool coverage against a 0.66 threshold); `src/StepExecutor.php` executes with per-step
error capture; `src/ReflectionWriter.php` writes the failure into the buffer.

Two deliberate decisions carry over from Chapter 6. The loop is **hand-written in every language** —
the gates are the lesson. And the example **vendors a copy of Chapter 6's buffer** instead of
importing across examples, so each example stands alone; in TypeScript and Python those copies are
byte-identical, and in PHP they are identical apart from the one `namespace` line PSR-4 forces to
differ. `tests/Integration/VendoredBufferTest.php` fails CI if a copy ever drifts.

## The three ports side by side

| | TypeScript (original) | Python | PHP (this repo) |
| --- | --- | --- | --- |
| Loop | hand-written, one `runReasoningLoop()` function | hand-written, one `run_reasoning_loop()` | hand-written, split across `ReasoningLoop` / `PlanGate` / `StepExecutor` / `ReflectionWriter` |
| Plan schema | `zod` `PlanSchema.safeParse` | `pydantic` `Plan(BaseModel)` | hand-written `PlanParser` (`parse()` throws / `tryParse()` reports — Zod's pair) |
| **`LoopResult`** | **discriminated union** `{ ok: true; … } \| { ok: false; … }` | **one dataclass** with optional fields | **`LoopResult` interface + `LoopSuccess` / `LoopFailure`** |
| Execution model | `async` | `async` | synchronous — the loop is strictly sequential, so `async` would be ceremony |
| Live proposer | inline `fetch` in `propose.ts` | `httpx` in `llm.py` | `guzzlehttp/guzzle` behind an `Llm` seam (`OfflineLlm` / `OpenRouterLlm` / `LlmFactory`) |
| Offline proposer | scripted 3-plan cycle | scripted 3-plan cycle | scripted 3-plan cycle (`ScriptedProposer`) |
| Vendored Ch 6 buffer | byte-identical to `ch06/buffer.ts` | byte-identical to `ch06/buffer.py` | identical **apart from the `namespace` line**, enforced by a test |
| Clock | `Date.now()` inline | injected | injected via `LoopSettings` |
| Model default | `~anthropic/claude-haiku-latest` | same | same |

`LoopResult` is the row worth reading twice: it is the same union expressed three ways, and each
language picks the shape its type system actually rewards. PHP cannot narrow on a boolean field, so
two classes behind an interface is the faithful translation rather than an extra abstraction.
