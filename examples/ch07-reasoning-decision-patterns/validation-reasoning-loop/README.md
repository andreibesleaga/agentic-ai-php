# validation-reasoning-loop (Chapter 7 §7.11 — Reasoning and Decision Patterns)

PHP port of the TypeScript original at
[`agentic-ai-architectures/examples/ch07-reasoning-decision-patterns/validation-reasoning-loop`](https://github.com/andreibesleaga/agentic-ai-architectures/tree/main/examples/ch07-reasoning-decision-patterns/validation-reasoning-loop).

The loop runs the §7.8 flow: **propose → validate → score → execute → reflect**. Nothing a reasoner
proposes touches a tool until a typed schema, a symbolic constraint validator (§7.6.2 Soft Symbolic
Control) and a numeric quality score have all cleared it. Rejections force another attempt, up to a
fixed cap. Failures land in the **vendored Chapter 6 Experience Buffer** with a verbalised
reflection attached.

Stack: **zero new dependencies** — `guzzlehttp/guzzle` is already a repo-root dependency, and the
Chapter 6 buffer is vendored rather than depended on.

## Product design

See [`docs/PRODUCT.md`](./docs/PRODUCT.md) for the unified PRD / SPEC / user stories / architecture.

## What it demonstrates

| Primitive | Where to find it |
| --------- | ---------------- |
| **System-1 hypothesis generation** | `ScriptedProposer` / `LlmProposer` |
| **Gate 1 — the schema gate** | `PlanParser` (`parse()` throws, `tryParse()` reports — Zod's pair) |
| **Gate 2 — System-2 constraint validation** (§7.6.2) | `PlanValidator` |
| **Gate 3 — meta-cognitive scoring** (§7.8 step 4) | `PlanScorer` |
| **All three gates, in order, before any tool fires** | `PlanGate::admit()` |
| **Execution with per-step error capture** | `StepExecutor::execute()` |
| **Reflection persistence** (§6.4) | `ReflectionWriter` → the vendored `ExperienceBuffer` |
| **The LLM seam** | `Llm` + `OfflineLlm` + `OpenRouterLlm` + `LlmFactory` |

The central pedagogical move of the chapter is composition: this loop is the Chapter 4 loop, plus
the Chapter 4 evaluator-optimizer idea, plus the Chapter 6 experience buffer — three chapters
clicked together.

## Module layout

```
src/
├── ── vendored from Chapter 6 (see below) ──
│   ExperienceBuffer.php  Experience.php  ExperienceValidator.php  SumTree.php
│   Outcome.php  Randomizer.php  NativeRandomizer.php
│   ExperienceBufferException.php  InvalidExperienceException.php  CorruptBufferFileException.php
├── ── this example's own code ──
├── Step.php / Plan.php            # the typed plan, plus the JSON-stringify-compatible signature
├── PlanParser.php                 # gate 1: schema
├── PlanValidator.php              # gate 2: soft symbolic constraints
├── PlanScorer.php                 # gate 3: required-tool coverage
├── PlanGate.php                   # the three gates in order
├── Rejection.php / RejectionReason.php
├── ReasoningLoop.php              # propose -> admit -> execute, bounded by maxIterations
├── StepExecutor.php               # per-step execution + error capture + exhaustion
├── ReflectionWriter.php           # failure -> Experience, into the vendored Ch 6 buffer
├── LoopResult.php / LoopSuccess.php / LoopFailure.php
├── LoopSettings.php               # required tools, maxIterations, scoreThreshold, clock
├── Clock.php / SystemClock.php    # injected epoch-ms clock (TS calls Date.now() inline)
├── Proposer.php / ScriptedProposer.php / LlmProposer.php
├── Llm.php / OfflineLlm.php / OpenRouterLlm.php / LlmFactory.php
├── ToolDispatcher.php / MockTools.php
└── ValidationReasoningLoopException.php / InvalidPlanException.php / ToolFailureException.php
bin/
└── main.php                       # CLI demo
tests/
├── Support/                       # LoopHarness, FixedClock, StubLlm, StubProposer, RecordingDispatcher
├── Unit/                          # PlanParser, PlanValidator, PlanScorer, the LLM seam
├── Integration/                   # the loop itself (the loop.test.ts port) + the vendoring invariant
└── E2E/                           # bin/main.php as a process, + LiveSmokeTest (@group live)
```

### The vendored buffer

Ten files in `src/` are a **copy of Chapter 6's
[`experience-buffer/src/`](../../ch06-memory-patterns/experience-buffer/src/)** — a deliberate copy,
not an import across examples and not a Composer path repository, so each example stays
self-contained and runnable on its own. That is exactly what the TypeScript companion does with
`buffer.ts`.

Each vendored file is **identical to its Chapter 6 original apart from the one `namespace` line**
that PSR-4 forces to differ. Verify it yourself:

```bash
# from the repo root — prints nothing when the copies are in sync
for f in $(ls examples/ch06-memory-patterns/experience-buffer/src); do
  diff -I '^namespace ' \
    "examples/ch06-memory-patterns/experience-buffer/src/$f" \
    "examples/ch07-reasoning-decision-patterns/validation-reasoning-loop/src/$f"
done
```

This is not left to discipline: `tests/Integration/VendoredBufferTest.php` asserts the same thing on
every CI run, so a copy that drifts fails the build. (The TypeScript pair once drifted by two comment
lines.) `rector.php` additionally skips ch07's `ExperienceBuffer.php`, so an automated modernisation
cannot rewrite one copy and not the other. **If you edit one copy, re-copy it to the other.**

All of the buffer's own simplifications vs the TypeScript version are documented in the
[Chapter 6 README](../../ch06-memory-patterns/experience-buffer/README.md#simplifications-vs-the-typescript-version).

## Run offline

```bash
# from the repo root
php examples/ch07-reasoning-decision-patterns/validation-reasoning-loop/bin/main.php

# with your own goal
php examples/ch07-reasoning-decision-patterns/validation-reasoning-loop/bin/main.php \
  "Summarise the Outer Space Treaty in one paragraph."
```

Exits `0` with no key set. The scripted proposer makes the run fully deterministic:

```
Validation Reasoning Loop — proposer: scripted (no API key)

Goal: Draft a one-paragraph briefing about the Vienna Convention.

Loop iterations: 3
Plan accepted (3 steps):
  1. search({"query":"topic"}) — evidence: seed-source
     result: {"tool":"search","query":"topic","hits":["doc-A","doc-B"]}
  2. validate-evidence({"ids":["doc-A"]}) — evidence: doc-A
     result: {"tool":"validate-evidence","ok":true,"citations":["doc-A"]}
  3. draft({"topic":"topic"}) — evidence: doc-A
     result: {"tool":"draft","topic":"topic","words":120}

Experience Buffer reflections written (0):
```

**Iterations = 3** because the loop rejects the first scripted plan at the **schema** gate
(`schema-invalid` — one step cites no evidence, and the schema requires at least one), rejects the
second at the **score** gate (`meta-cognitive-score-too-low` — it skips the required
`validate-evidence` tool, scoring 0.5 against a 0.66 bar), and admits the third. Nothing failed, so
the buffer stays empty — reflections are for failures, not a log of everything that happened.

> **A note worth reading if you are comparing with the TypeScript source.** Scripted plan 1 is
> rejected as `schema-invalid`, **not** as `missing-evidence`. The TypeScript source once carried a
> comment claiming otherwise; that comment was a bug and has since been corrected upstream. Because
> `evidence` has a minimum length of one, a schema-valid plan can never have an empty evidence
> array, so `PlanValidator`'s `missing-evidence` branch is unreachable in normal operation. It is
> reachable — and tested — only from a hand-built `Plan` that bypasses the schema gate, which is
> exactly what `tests/Unit/PlanValidatorTest.php` does (the TypeScript test uses an `as Step` cast
> for the same purpose). The rule stays in the validator because the manuscript lists it, and
> because a caller that skips the schema gate still gets checked.

## Run live (env vars)

```bash
cp examples/ch07-reasoning-decision-patterns/validation-reasoning-loop/.env.example \
   examples/ch07-reasoning-decision-patterns/validation-reasoning-loop/.env
$EDITOR examples/ch07-reasoning-decision-patterns/validation-reasoning-loop/.env  # set OPENROUTER_API_KEY

php examples/ch07-reasoning-decision-patterns/validation-reasoning-loop/bin/main.php
```

| Variable | Required | Default | Effect |
| -------- | :------: | ------- | ------ |
| `OPENROUTER_API_KEY` | No | *(unset)* | Set → the proposer calls a real LLM. Unset → the deterministic scripted proposer. |
| `OPENROUTER_MODEL` | No | `~anthropic/claude-haiku-latest` | The model the proposer uses (same default as the TypeScript original). |
| `RUN_LIVE_TESTS` | No | *(unset)* | Must be `1`, together with a key, for the live smoke test to run. |

The defaults are OpenRouter's rolling aliases, which always point to the newest model of a family; the book prints `google/gemini-2.5-flash` and `google/gemini-2.5-pro`, which OpenRouter stopped serving in December 2026. Set the variable to pin a specific model.

Any failure of the live call — missing key, non-2xx, timeout, unparseable JSON — falls back to the
identical scripted proposer. The loop never crashes because a provider was unreachable, and no
provider error leaks into the reasoning trace.

## Test

```bash
# offline, deterministic, no key needed — this is what CI runs
php vendor/bin/phpunit --testsuite ch07

# the live smoke test, excluded by default
RUN_LIVE_TESTS=1 OPENROUTER_API_KEY=sk-or-... \
  php vendor/bin/phpunit --testsuite ch07 --group live
```

48 offline tests (the `loop.test.ts` port plus the schema gate, the LLM seam, and the vendoring
invariant), and 2 live tests excluded by default. Every clock is fixed and every randomiser seeded;
no test reads the wall clock, the real environment, or the network.

### Acceptance criteria (Table 7-4)

| # | Criterion | How it's verified |
| - | --------- | ----------------- |
| (a) | Every plan passes the validator before any tool fires | `testATheValidatorGatesEveryStepBeforeAnyToolFires`: a recording dispatcher shows only the admitted plan's tools ever ran |
| (b) | Failed validation re-proposes, up to a deterministic cap | `testBFailedValidationReProposes...`: converges in 3; `maxIterations: 2` forces failure at 2 |
| (c) | Every executed step records evidence citations | `testCEveryExecutedStepRecordsEvidenceCitations` |
| (d) | Rejections + reflections persist into the Ch 6 buffer | `testDAStepFailure...` and `testDAnIterationCeilingFailure...` both assert the written reflection |

## Simplifications vs the TypeScript version

- **The loop is synchronous.** The TypeScript and Python versions are `async` because their
  dispatchers are. PHP has no ambient event loop, and this loop is strictly sequential anyway —
  every step waits for the previous one, by design, because a later step may depend on an earlier
  one's evidence. `async` here would be ceremony with no concurrency behind it.
- **Schemas: hand-written parsers instead of Zod.** `PlanSchema.safeParse(candidate)` becomes
  `PlanParser::tryParse()`, with the same field set and the same two minimums (`steps` ≥ 1,
  `evidence` ≥ 1). The parser exposes Zod's exact pair — `parse()` throws, `tryParse()` reports —
  and the loop uses the reporting one, because a model proposing nonsense is an expected event
  rather than an error condition.
- **`LoopResult` is an interface with two implementations, not one class.** TypeScript's
  `{ ok: true; plan; results } | { ok: false; error; partial? }` is a discriminated union, and PHP
  has no narrowing on a boolean field. `LoopSuccess` / `LoopFailure` behind a `LoopResult` interface
  is the faithful translation: a caller writes `instanceof LoopSuccess` and gets exactly the fields
  that case has. (The Python port collapsed the same union into one dataclass with optional fields —
  a different trade, noted here because the three repos differ on this one point.)
- **The loop is split across four classes where the TypeScript has one function.** `ReasoningLoop`
  keeps the flow; `PlanGate` holds the three gates; `StepExecutor` runs the steps; `ReflectionWriter`
  writes the memories. This is what keeps each file readable in one pass and each gate independently
  testable — and it is why "no tool fires until every gate has cleared" is a property of one method
  rather than of a sequence of `continue` statements.
- **The live call is isolated behind an `Llm` seam.** The TypeScript keeps `fetch` inline in
  `propose.ts`. The house convention puts every LLM touchpoint behind a per-example interface whose
  contract is "return null, never throw", which is what makes `LlmProposer` a two-line fallback and
  the whole offline suite keyless.
- **HTTP transport: Guzzle rather than a provider SDK.** The TypeScript issues a raw `fetch` against
  `https://openrouter.ai/api/v1/chat/completions`; Guzzle mirrors that request 1:1 — same URL,
  headers, `response_format` and `max_tokens: 600`. Guzzle is already a repo-root dependency, so
  this adds nothing.
- **Injected clock.** `LoopSettings::$clock` defaults to a real epoch-milliseconds clock (the
  `Date.now()` equivalent) and is replaced with a fixed one in every test. The TypeScript calls
  `Date.now()` inline, which puts the wall clock inside both the reflection id and its `ts`.
- **The redundant-call signature is computed on `Step`, once.** `Step::signature()` renders the args
  exactly as `JSON.stringify` would — no spaces, slashes unescaped, and an empty argument object as
  `{}` rather than PHP's `[]` — so a PHP run and a TypeScript run compute the same signature string.
  The TypeScript builds it inline in two places.
- **`REQUIRED_TOOLS` is a typed class constant** on `MockTools`, the PHP analogue of TypeScript's
  `as const` array. Call sites use it directly rather than spreading it.
- **The LLM-seam and schema-gate tests have no TypeScript counterpart.** The original exercises its
  fallback only implicitly and trusts Zod for the schema; writing both by hand means owning both
  sets of cases.
- **`tests/Integration/VendoredBufferTest.php` has no counterpart either.** It turns the vendoring
  invariant from a README promise into a CI failure.

## Differences from the manuscript snippet (§7.11.4)

Inherited unchanged from the TypeScript original:

- The buffer is the real `ExperienceBuffer` rather than the manuscript's `any` adapter; test (d)
  verifies persistence through the vendored Chapter 6 module.
- The proposer is a real collaborator with both an LLM-backed and a scripted implementation; the
  manuscript leaves `propose` abstract.
- A small mock toolset exists so the loop can actually execute steps; the manuscript treats
  `dispatch` as abstract.

## Production notes

How this would change at scale, without changing what the example teaches:

- **The gates would be pluggable and ordered by cost.** Schema, then symbolic rules, then score is
  already cheapest-first; a real system adds policy checks (cost ceilings, PII, tool permissions)
  and wants them declared rather than hard-coded into one `admit()`.
- **Rejections would be a metric, not just a prompt.** The distribution of `RejectionReason` over
  time is the single most useful signal this design produces — a spike in
  `meta-cognitive-score-too-low` says the prompt, not the model, needs work. Chapter 14 is where
  that instrumentation belongs.
- **Reflections would be retrieved, not just written.** The buffer is written to here and read only
  by the demo. The payoff comes from feeding the top-priority reflections back into the proposer's
  prompt — which is Chapter 6's retrieval half meeting Chapter 7's reasoning half.
- **Tool execution would need timeouts and idempotency keys.** `StepExecutor` catches whatever a
  tool throws, which is right, but a real dispatcher also has to bound how long a tool may take and
  make retries safe. Both are omitted because they would double the size of the one class a reader
  is meant to follow.

## License

MIT — see [LICENSE](../../../LICENSE).
