# validation-reasoning-loop (PHP, Chapter 7 §7.11 — Reasoning and Decision Patterns) — Product Design

> Companion document for **Chapter 7 §7.11** of *Agentic AI Architectures: Multi-Agent System Patterns with TypeScript*, PHP port. Ported from the TypeScript original's [`docs/PRODUCT.md`](https://github.com/andreibesleaga/agentic-ai-architectures/tree/main/examples/ch07-reasoning-decision-patterns/validation-reasoning-loop/docs/PRODUCT.md).

## 1. Summary

A reasoning loop that refuses to let a plan touch a tool until it has survived three gates: a typed schema, a set of symbolic constraints it cannot argue with, and a numeric self-assessment. A refusal is not a dead end — it goes back to the proposer *with its reason*, so the next attempt is a correction rather than a retry. Whatever the loop ends up failing at becomes a durable memory in the (vendored) Chapter 6 Experience Buffer.

**Zero new dependencies**: Guzzle is already a repo-root dependency, and Chapter 6's buffer is vendored rather than depended on.

## 2. PRD — Product Requirements

- **Audience.** A reader of Chapter 7 who wants "validated reasoning" to be something they can run and break, and a developer who wants a gate pipeline they can copy.
- **Problem.** A model asked to plan will confidently produce plans that are malformed, that repeat work already done, that violate a mutual-exclusion rule, or that skip the very step that made the task safe. Discovering any of that *after* the tools have run is the expensive way to find out.
- **Goals.** (a) no tool call before every gate has cleared; (b) a refusal carries a machine-readable reason back to the proposer; (c) the loop always terminates, inside a declared iteration ceiling; (d) both failure modes — a step that threw, and an exhausted ceiling — leave a reflection behind; (e) it runs, and is fully tested, with no API key.
- **Non-goals.** A planning algorithm, a tool registry, retries with backoff, concurrency, or reflection *retrieval* (the buffer is written here; feeding it back into the prompt is the natural next step and is deliberately left out).
- **Acceptance criteria (Table 7-4).** (a) every plan passes through the validator before any tool fires; (b) failed validation forces a re-proposal, up to a deterministic cap; (c) each step records the evidence citations consulted; (d) rejections and reflections persist into the Chapter 6 Experience Buffer.

## 3. SPEC — Functional & Non-Functional

**Functional**

- `src/PlanParser.php` — gate 1. `parse()` throws, `tryParse()` reports; `steps` ≥ 1 and `evidence` ≥ 1 per step.
- `src/PlanValidator.php` — gate 2 (§7.6.2): `missing-evidence`, `redundant-tool-call`, `mutual-exclusion-violated`.
- `src/PlanScorer.php` — gate 3 (§7.8 step 4): required-tool coverage in [0, 1].
- `src/PlanGate.php` — the three, in that order, returning `Plan|Rejection`.
- `src/ReasoningLoop.php` — propose → admit → execute, bounded by `maxIterations`.
- `src/StepExecutor.php` — per-step dispatch, error capture, and the iteration-ceiling path.
- `src/ReflectionWriter.php` — failure → `Experience` → the vendored buffer.
- `src/Llm.php` + `OfflineLlm` + `OpenRouterLlm` + `LlmFactory` — the three-arm seam.
- `src/ScriptedProposer.php` / `src/LlmProposer.php` — System-1 hypothesis generation.
- `src/MockTools.php` — search / validate-evidence / draft / execute / boom, and `REQUIRED_TOOLS`.
- `bin/main.php` — the demo.

**Non-functional**

- PHP 8.3+, no framework, no new dependency.
- PHPStan level 9, PHPMD complexity ruleset, PSR-12 — all clean.
- **Keyless-green is a hard requirement**: the suite passes and the demo exits 0 with no key, no network and no Docker.
- Determinism: injected clock, seeded randomiser, scripted proposer — no wall clock and no unseeded randomness in any assertion.
- The loop is **synchronous**. It is strictly sequential by design, and PHP has no ambient event loop; `async` would be ceremony with no concurrency behind it.

**Out-of-scope**

- Retrieval of past reflections into the prompt; tool timeouts and idempotency; concurrent step execution.

## 4. User Stories

1. *As a reader of Chapter 7, I want to watch two plans get refused and the third get through, so that "validated reasoning" becomes a sequence I can point at.*
   - Given `php .../bin/main.php` with no key, when it runs, then it reports `Loop iterations: 3` and prints the three executed steps with their evidence.

2. *As an agent author, I want a refusal to tell the proposer what was wrong, not just that something was.*
   - Given a plan rejected at the schema gate, when the loop proposes again, then the proposer receives a `Rejection` carrying `schema-invalid` (and the offending step id where one step is to blame).

3. *As an operator, I want the loop to stop rather than argue with itself forever.*
   - Given a proposer that never produces an admissible plan, when `maxIterations` is reached, then the loop returns a failure at exactly that iteration count and writes an `exhausted N iterations; last rejection: …` reflection.

4. *As an agent author, I want a tool blowing up to teach the system something.*
   - Given a step whose tool throws, when the loop catches it, then a reflection naming the step and the error is written to the buffer at priority 1.0, and the partial results are preserved.

5. *As a developer without an API key, I want everything to work anyway.*
   - Given no `OPENROUTER_API_KEY`, when the demo or the suite runs, then the scripted proposer drives the loop deterministically; and given a key whose provider then fails, the identical scripted path runs instead of an exception escaping.

## 5. Architecture

```
                    ┌────────────┐   candidate (mixed — may be rubbish)
   goal ───────────▶│  Proposer  │──────────────────────┐
        ▲           └────────────┘                      ▼
        │            scripted, or LLM        ┌────────────────────┐
        │                                    │      PlanGate      │
        │  Rejection (reason + step id)      │  1 schema          │
        └────────────────────────────────────│  2 constraints     │
                                             │  3 score           │
                                             └────────────────────┘
                                                       │ Plan (admitted)
                                                       ▼
                                             ┌────────────────────┐
                                             │    StepExecutor    │──▶ ToolDispatcher
                                             └────────────────────┘
                                                       │ failure
                                                       ▼
                                             ┌────────────────────┐
                                             │  ReflectionWriter  │──▶ ExperienceBuffer
                                             └────────────────────┘        (vendored, Ch 6)
```

Same behaviour as the TypeScript original, which inlines all of this in one `runReasoningLoop` function. The split is what makes each gate independently testable and turns "no tool fires before every gate clears" into a property of one readable method.

## 6. Implementation Map

| Chapter primitive (§) | Implementation |
|---|---|
| System-1 hypothesis generation | `ScriptedProposer` / `LlmProposer` |
| Schema gate (`PlanSchema.safeParse`) | `PlanParser::tryParse()` |
| Soft Symbolic Control (§7.6.2) | `PlanValidator` + `RejectionReason` |
| Meta-cognitive score gate (§7.8 step 4) | `PlanScorer`, threshold `LoopSettings::DEFAULT_SCORE_THRESHOLD` = 0.66 |
| Bounded re-proposal | `ReasoningLoop::run()`, `LoopSettings::DEFAULT_MAX_ITERATIONS` = 5 |
| Per-step error capture | `StepExecutor::execute()` |
| Reflection persistence (§6.4) | `ReflectionWriter` → the vendored `ExperienceBuffer` |
| The offline/live seam | `Llm` + `LlmFactory` |

## 7. Composition with Chapter 6, and the vendoring rule

The loop's buffer is the **vendored, standalone** Chapter 6 `ExperienceBuffer`: ten files copied into this example's `src/`, each identical to its original apart from the one `namespace` line PSR-4 forces to differ. It is a copy rather than a shared package so that each example stays self-contained and runnable on its own — the same choice, for the same reason, that the TypeScript companion makes with `buffer.ts`.

A copy is only honest if it stays a copy, so the invariant is enforced rather than documented: `tests/Integration/VendoredBufferTest.php` fails the build if any vendored file drifts, and `rector.php` skips ch07's `ExperienceBuffer.php` so an automated modernisation cannot rewrite one copy and not the other.

This is the chapter's central pedagogical move: the reasoning loop is the Chapter 4 loop + the Chapter 4 evaluator-optimizer + the Chapter 6 experience buffer, composed.

## License

MIT — see [LICENSE](../../../../LICENSE).
