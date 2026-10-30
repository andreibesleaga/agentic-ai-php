# Observable Agent — Product Design

> Companion document for **Chapter 14 §14.9** of *Agentic AI Architectures* —
> PHP replica of the TypeScript original at
> [`agentic-ai-architectures/examples/ch14-observability-testing-economics/observable-agent`](https://github.com/andreibesleaga/agentic-ai-architectures/tree/main/examples/ch14-observability-testing-economics/observable-agent).
> The project's [`../README.md`](../README.md) carries the guardrail table, the
> two-client split, the mutation-testing section and the full list of
> deviations; this document is the unified product view.

## 1. Summary

The simplest observable autonomous agent: a ReAct-shaped loop with telemetry at
every level, three **hard guardrails** (token / iteration / wall clock), a
**circuit breaker** that degrades to a smaller model at 75 % of the token
budget, and a **Verifier Agent** — different client, different wire protocol,
different model family, on purpose — that gates the final output.

Every exit path, success or failure, is the same typed `Result`. The loop never
raises on a model or transport failure, and that is what keeps the guard
reasons a *complete* failure taxonomy instead of a partial one: if a transport
error could escape, there would be a fifth failure mode nobody declared.

Runs on PHP 8.3 against OpenRouter: the loop through `openai-php/client`
(`withBaseUri('https://openrouter.ai/api/v1')`, the same configuration ch03 and
ch10 use), the verifier through the official `anthropic-ai/sdk` aimed at
`https://openrouter.ai/api` — OpenRouter's Anthropic-shaped surface. Offline by default —
with no `OPENROUTER_API_KEY`, both stacks hand back deterministic stubs and the
whole thing runs with zero network calls.

## 2. PRD (§14.9.1)

| Field | Specification |
| --- | --- |
| **Goal** | Run an autonomous task in a ReAct-style loop with full telemetry, hard token / iteration / wall-clock guardrails, a Verifier Agent that gates the final output, and a circuit breaker that degrades to a smaller model when 75 % of the budget is consumed. |
| **Users** | A developer running the agent locally; the production target is a PHP service shipping the same OpenTelemetry spans to a collector over OTLP, or to a hosted backend over REST (Langfuse, LangSmith), or sitting behind a gateway (Helicone). |
| **Inputs** | A user goal in natural language; a tool catalog (not exercised in this minimal example — the manuscript explicitly defers tool dispatch). |
| **Outputs** | A typed `Result` (`{ok: true, output, iterations, totalTokens}` or `{ok: false, reason, iterations, totalTokens}`) plus a span tree on stdout. |
| **Non-goals** | AP2 / x402 / AgentKit integration; multi-agent orchestration; durable suspension. Those build on this chassis but are out of scope for the simplest example. |
| **Acceptance** | (a) Every step emits a span with GenAI semantic-convention attributes. (b) `MAX_TOKENS`, `MAX_ITERATIONS` and `MAX_WALL_CLOCK_MS` are enforced as hard runtime guards. (c) On 75 % budget consumption the loop degrades to a smaller model. (d) The Verifier Agent gates the final answer; rejection returns `{ok: false, reason: "verifier-rejected: …"}`. (e) The instrumentation pins to OTel (SemConv v1.36.0+) with the `gen_ai_latest_experimental` opt-in and is regression-tested against the current spec. (f) *PHP addition:* the whole suite passes with no API key, no network and no clock dependence. |

> **Fidelity note.** The table reproduces the manuscript's PRD as carried by the
> TypeScript original; the *Users* and *Outputs* rows are reworded for this PHP
> port, and criterion (d)'s rejection reason carries the verifier's
> explanation. Criterion (f) has no manuscript counterpart — it is this repo's
> keyless-green invariant.
>
> **Criterion (e) is not implemented here, exactly as in the TypeScript
> original.** `Planner`, `Verifier` and `Agent` set GenAI-style span attributes
> by hand as string literals (`gen_ai.system`, `gen_ai.operation.name`,
> `gen_ai.request.model`, `gen_ai.usage.input_tokens` /
> `gen_ai.usage.output_tokens`). `open-telemetry/sem-conv` is present — the SDK
> depends on it — but the project pins no SemConv version, sets no
> `OTEL_SEMCONV_STABILITY_OPT_IN`, and has no test regression-checking the
> emitted attribute names against the current release. Deliberate scope for a
> teaching example: the skeleton shows the *shape* of GenAI telemetry, and
> literals keep the names readable on the page; pinning the convention version
> is production hygiene left to the reader.
>
> **Criterion (a), by contrast, is *more* strongly satisfied here than in the
> original**, because this port exports its spans into a recording exporter — so
> "every step emits a span" is asserted by `tests/Unit/TracingTest.php`, against
> the `SpanData` a collector would receive, rather than asserted about.

## 3. SPEC — functional & non-functional

**Functional**

- `src/Loop/Agent::run(string $goal): Result` — the ReAct loop. One span per
  transition, guards checked at the top of every iteration, `FINAL:` as the
  stop condition, verifier gate on the candidate answer.
- `src/Loop/Guardrails` — `tripped()` (tokens then wall clock, in that order)
  and `mustDegrade()` (inclusive at exactly `DEGRADE_AT`, one-way).
- `src/Loop/Planner::plan()` — one traced model call carrying the GenAI
  attributes and the per-call `max_tokens` of 1024.
- `src/Verification/Verifier::verify()` — PASS / `REJECT: <reason>` / anything
  else / empty all map to a `VerifierVerdict`; it never raises.
- `src/Verification/AnthropicVerifierClient` — the official `anthropic-ai/sdk`
  behind the `VerifierClient` port, plus the offline-fallback arm;
  `VerifierClientFactory` aims the SDK at OpenRouter and picks the lane.
- `src/Loop/OpenRouterAgentClient` / `OfflineAgentClient` — the loop's live and
  keyless lanes behind one narrow interface.
- `src/ClientFactory` / `src/AgentFactory` — the composition root: two stacks
  that share nothing but an API key.
- `src/Tracing/Tracer` + `Span` + `ConsoleSpanExporter` — a real
  `open-telemetry/sdk` pipeline (`TracerProvider` → `SimpleSpanProcessor` →
  exporter) with the example's own readable console format; `spans()` and
  `span(name)` expose the exported `SpanData` for tests.
- `bin/main.php` — print the mode banner, run the goal (or the default one),
  print the trace and the `Result` as JSON, exit `0` / `1` / `99`.

**Non-functional**

- PHP 8.3 floor; PHPStan level 9; PHPMD complexity ruleset; PSR-12.
- **Keyless-green:** the suite passes with no API key, no network, no Docker,
  and `tests/E2E/CliTest.php` checks that at the process boundary with the key
  actively unset in the child environment.
- **Deterministic:** no wall clock and no randomness in logic or assertions.
  `Clock` is a constructor dependency defaulting to a *monotonic* millisecond
  clock; the wall-clock guardrail test drives a `FixedClock` that jumps. The
  same injected clock stamps the OpenTelemetry spans — passed explicitly to
  `setStartTimestamp()` / `addEvent()` / `end()`, never through the SDK's global
  `Clock::setDefault()`, which is the static mutable state this repo's rules forbid.
- **No new dependency.** `openai-php/client`, `anthropic-ai/sdk`,
  `guzzlehttp/guzzle` and `open-telemetry/sdk` are all already root
  dependencies, and none of this needs a PECL extension. OTLP export would need
  one more package (`open-telemetry/exporter-otlp`) and is therefore documented
  rather than wired (see §7).
- Privacy default (§14.2.3): only metadata on spans — model id, token counts,
  goal *length* — never message bodies, and no code path that could.

**Out-of-scope**

- Tool dispatch; SemConv version pinning and regression tests (criterion (e));
  AP2 / x402 wallets; durable execution; OTLP span export (a second package, `open-telemetry/exporter-otlp`, that this repo does not require).

## 4. User stories

1. *As an SRE, I want every model call traced so that I can debug latency
   without instrumenting each chapter individually.*
   - Given the tracer is constructed before the agent, when the loop and the
     verifier run, `agent.execute` / `agent.plan` / `verifier.check` spans carry
     GenAI attributes and land on stdout in completion order.

2. *As a finance lead, I want runaway loops bounded so that I never get a
   surprise bill.*
   - Given hard caps on tokens, iterations and wall-clock time, when any cap is
     hit the loop returns `{ok: false, reason: …}` — it does not ask, and the
     model cannot argue.

3. *As a quality engineer, I want a Verifier Agent of a different family so
   that single-model failure modes don't pass review.*
   - Given the loop runs `google/gemini-2.5-flash` through
     `openai-php/client`, when the verifier grades the candidate it runs
     `openai/gpt-4o-mini` through a different interface, a different HTTP stack
     and a different wire protocol (§14.6.2).

4. *As an operator, I want graceful degradation at 75 % budget so that a
   near-full budget still produces* some *answer.*
   - Given usage crosses `DEGRADE_AT`, when the next iteration starts, the
     model swaps PRIMARY → SMALL, a `circuit-breaker.degrade` span event
     records the swap with both model ids and the token count, and the run
     continues to a normal successful `Result`.

5. *As a test author, I want the whole thing exercisable with no key so that CI
   never depends on a live model.*
   - Given the narrow client interfaces and `tests/Support/`, when
     `php vendor/bin/phpunit --testsuite ch14` runs, 89 tests covering every
     guard boundary, the breaker, all four verdict shapes, the span tree and
     all three arms of the offline-fallback invariant pass with zero network
     calls in under a second.

6. *As a reviewer, I want to know the tests actually check something, not just
   execute it.*
   - Given `composer mutate`, when Infection rewrites the comparisons in
     `Guardrails`, the boundary tests at `MAX - 1` / `MAX` / `MAX + 1` kill the
     mutants that a coverage-only suite would let survive.

## 5. Architecture

```
bin/main.php
  │
  ├─ Tracer(MonotonicClock)                     # OTel TracerProvider
  │    └─ SimpleSpanProcessor ─► ConsoleSpanExporter  # prints + records
  │
  └─ AgentFactory
       └─ ClientFactory ──┬─ agentClient()    ─► OpenRouterAgentClient ─► openai-php/client
       │                  │                        └─ on failure ─► OfflineAgentClient
       │                  └─ verifierClient() ─► AnthropicVerifierClient ─► anthropic-ai/sdk
       │                     (VerifierClientFactory)   │  (PSR-18, discovered)
       │                                               └─ on failure ─► OfflineVerifierClient
       └─ Agent
            ├─ Guardrails(Clock)   tokens -> wall clock -> breaker threshold   §14.4
            ├─ Planner             one `agent.plan` span per iteration         §14.3
            └─ Verifier            one `verifier.check` span, total parsing    §14.6
                 └─► Result (ok | budget-exhausted | wall-clock-exceeded
                              | iteration-cap | verifier-rejected: …)          §14.9
```

The two stacks below `ClientFactory` never meet. `Loop\AgentClient` and
`Verification\VerifierClient` are unrelated types, so there is no object either
role could be handed by mistake — the §14.6.2 property is maintained by the
type system rather than by discipline.

## 6. Implementation map

| Chapter primitive (§) | Implementation |
| --- | --- |
| OTel + GenAI semantic conventions (§14.3) | `src/Tracing/` on `open-telemetry/sdk`; attributes set in `Loop/Planner.php`, `Verification/Verifier.php`, `Loop/Agent.php` |
| Privacy default (§14.2.3) | Structural: only metadata is ever set on a span; asserted by `TracingTest` |
| Hard guardrails (§14.4) | `src/Loop/Guardrails.php`, checked at the top of every iteration in `Agent::run()` |
| Circuit breaker (§14.4.2) | `Guardrails::mustDegrade()` + `Agent::degrade()` + the `circuit-breaker.degrade` span event |
| Verifier Agent (§14.6) | `src/Verification/` — a separate interface, client, protocol and model family |
| LLM gateway pattern (§10.3.2) | `src/ClientFactory.php` + the two base URLs in `Config` |
| The offline/live switch (repo invariant) | `ClientFactory::agentClient()` / `VerifierClientFactory::make()` |
| Typed failure taxonomy (§14.9) | `src/Loop/Result.php` + the reason constants on `Guardrails` |
| Acceptance harness (§14.9) | `tests/Unit/{Guardrails,Budget,CircuitBreaker,Verifier,Agent,Tracing,Tracer}Test.php`, `tests/Integration/`, `tests/E2E/` |
| Testing economics (§14.7-ish) | The README's mutation-testing section + `infection.json5` at the repo root |

## 7. Deviations from the TypeScript original

The full, honest list is the README's *Simplifications vs the TypeScript
version* section. In brief: OpenTelemetry is the real `open-telemetry/sdk` (no
PECL extension needed), with two deliberate deviations from its defaults — span
timestamps come from the injected `Clock` rather than OTel's global one, and the
console format is this example's own `SpanExporterInterface` rather than the
SDK's JSON dump. Traceloop is dropped: it auto-instruments the provider SDKs and
has no PHP equivalent, and the three spans are written by hand anyway. That
exporter also *records*, which makes acceptance criterion (a) testable for the
first time; the loop is synchronous rather than `async`; the clock is injected
and monotonic; `Guardrails` and `Planner` are extracted so the cap arithmetic
can be tested at its boundaries; `@anthropic-ai/sdk` becomes the official
`anthropic-ai/sdk` for PHP, adopted *behind* the `VerifierClient` port so the
offline-fallback seam survives, which if anything strengthens the §14.6.2 split
by making the two stacks share no type at all; `Result` groups
two of its five fields into a `RunProgress` value object while `toArray()`
reproduces the original JSON byte for byte; and — new here — both client stacks
gain the offline fallback the TypeScript version does not have, since that
version simply refuses to run without a key.

## 8. Summary

This is the **PHP runnable port** of §14.9.1–§14.9.4, kept faithful where the
constants and reason strings are printed in the book and simplified only where
a dependency would have hidden the lesson. The extra lines over the manuscript
skeleton are types, comments, dependency injection for testability, and
boundary error handling.

It is the smallest honest answer to "how do I instrument and gate an agent":
three spans, three caps, one breaker, one verifier that cannot share a failure
mode with what it checks, one typed result — and a test suite that proves each
of them fires without spending a cent, plus a mutation score that proves the
tests themselves are worth something.

## 9. References

- Manuscript: Ch 14 §14.2.3 (privacy default), §14.3 (OTel), §14.4 (guardrails
  and breaker), §14.6 (Verifier), §14.9 (this hands-on).
- Code: `src/`, `bin/main.php`, `tests/`.
- External: `openai-php/client` (against the OpenRouter gateway),
  `anthropic-ai/sdk` (official, aimed at OpenRouter's Anthropic-shaped surface),
  `guzzlehttp/guzzle` (the PSR-18 transport both discover, and the mock socket
  the integration tests inject).
- Observability from PHP: Langfuse and LangSmith over REST, Helicone as a
  gateway — see the README; all listed in `awesome-ai-php`.
- Original: `agentic-ai-architectures/examples/ch14-observability-testing-economics/observable-agent`
  (TypeScript).
- Sibling port: Python replica at
  `agentic-ai-python/examples/ch14-observability-testing-economics/observable-agent`.
