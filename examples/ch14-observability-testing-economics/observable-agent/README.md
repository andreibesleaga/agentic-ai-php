# observable-agent (Chapter 14 — Observability, Testing, Economics)

PHP replica of
[`ch14-observability-testing-economics/observable-agent`](https://github.com/andreibesleaga/agentic-ai-architectures/tree/main/examples/ch14-observability-testing-economics/observable-agent)
from the [TypeScript original](https://github.com/andreibesleaga/agentic-ai-architectures).

The simplest autonomous agent you can actually operate: a ReAct-shaped loop
where every step is traced, every cost is capped, and the final answer has to
get past a second model before anyone sees it.

## What it demonstrates

| § | Mechanism | Where it lives |
| - | --------- | -------------- |
| 14.3 | **Spans with GenAI semantic-convention attributes** on every step | `src/Tracing/`, attributes set in `Planner` / `Verifier` / `Agent` |
| 14.4 | **Three hard guardrails** — tokens, iterations, wall clock — checked before every model call and not overridable | `src/Loop/Guardrails.php` |
| 14.4.2 | **A circuit breaker** that degrades PRIMARY → SMALL at 75 % of the token budget, recorded as a span event | `Agent::degrade()` |
| 14.6 | **A Verifier Agent** gating the final answer, deliberately not sharing a failure mode with the loop | `src/Verification/` |
| 14.9 | **One typed `Result` on every exit path** — success, guardrail trip, verifier rejection | `src/Loop/Result.php` |

### The constants (§14.9.1, straight from the manuscript PRD)

```php
Config::MAX_TOKENS         = 50_000;   // hard token ceiling for a whole run
Config::MAX_ITERATIONS     = 8;        // hard ReAct iteration cap
Config::MAX_WALL_CLOCK_MS  = 30_000;   // hard wall-clock ceiling
Config::DEGRADE_AT         = 0.75;     // circuit-breaker threshold
```

And the closed set of failure reasons — asserted verbatim in the suite,
because a failure taxonomy with a typo in it is not a taxonomy:

`budget-exhausted` · `wall-clock-exceeded` · `iteration-cap` ·
`verifier-rejected: <why>` · (verifier internals: `verifier-pass`, `empty`)

### The span tree

```
[+] agent.execute        agent.goal_length=71 agent.decision=final_answer
  [.] agent.plan         agent.iteration=0 gen_ai.system=openrouter
                         gen_ai.request.model=google/gemini-2.5-flash
                         gen_ai.usage.input_tokens=18 gen_ai.usage.output_tokens=43
  [.] verifier.check     gen_ai.request.model=openai/gpt-4o-mini verifier.verdict=pass
```

Spans print when they **end**, so children appear before parents — the same
ordering OTel's `ConsoleSpanExporter` produces with an unbatched processor
(the TypeScript original passes `disableBatch: true` for exactly this reason).

Per §14.2.3 the privacy default is structural rather than a flag: only
metadata reaches a span — model id, token counts, the goal's *length*. There
is no code path in this example that could put a prompt or a reply on one, and
`TracingTest::no_span_ever_carries_message_content()` asserts it.

## The two-client split (§14.6.2) — the thing not to simplify away

The Byzantine argument is that **a check which shares its failure modes with
the thing it checks is not a check**. If the verifier is the same client, the
same SDK and the same model as the loop, then whatever made the loop wrong is
free to make the verifier agree.

The TypeScript original anchors that at two layers: a different SDK
(`@anthropic-ai/sdk` vs `openai`) and a different model family
(`openai/gpt-4o-mini` while the loop runs `google/gemini-2.5-flash`). **This
port keeps the split and adds a third layer**, because PHP's type system can
enforce it:

| | Loop | Verifier |
| --- | --- | --- |
| Interface | `Loop\AgentClient` | `Verification\VerifierClient` — **unrelated type** |
| Client | `openai-php/client` | vendored `AnthropicClient` (~70 LOC) |
| HTTP stack | the SDK's own transport | Guzzle / PSR-18 |
| Wire protocol | OpenAI chat completions | Anthropic Messages |
| Base URL | `https://openrouter.ai/api/v1` | `https://openrouter.ai/api` (the SDK shape appends `/v1/messages`) |
| Default model | `google/gemini-2.5-flash` | `openai/gpt-4o-mini` |

There is no object either role could accidentally share — not in production
(`ClientFactory` returns unrelated types) and not in the tests (the two
scripted doubles implement different interfaces). `ClientSeamTest` asserts it
directly. OpenRouter accepts the Anthropic Messages shape and dispatches to
whatever `model` names, including non-Claude models, which is how
`openai/gpt-4o-mini` is reachable through an Anthropic-shaped request.

Why vendor rather than install: there is no official Anthropic PHP SDK.
Community clients exist and are listed in
[`awesome-ai-php`](https://github.com/andreibesleaga/awesome-ai-php); this repo
vendors ~70 lines instead, for zero-dependency clarity — the same choice ch07
makes with its buffer.

## Observability in PHP

PHP has no OpenTelemetry story comparable to Python's or Node's.
`open-telemetry/opentelemetry-php` exists and is real, but it wants a PECL
extension plus a contrib package per instrumentation — a large amount of setup
to explain for three spans. So this example hand-rolls `src/Tracing/Tracer.php`
and `Span.php`: about sixty lines, the same call shape as the real API
(`setAttribute` / `addEvent` / `setStatus` / `end`), so moving to the SDK later
is mechanical.

**For real observability from PHP, go over REST.** Both
[Langfuse](https://langfuse.com) and [LangSmith](https://smith.langchain.com)
expose plain HTTP ingestion APIs — no extension, no exporter, just a POST from
the same Guzzle you already have. Both are listed in `awesome-ai-php`. The
shape of this example is ready for it: `Tracer::finish()` is the single choke
point every span passes through, so shipping spans somewhere is one method
body, not a refactor. Helicone is the other common answer for a PHP shop —
it sits in front of the provider as a gateway, so it needs no client changes
at all, only a different base URL.

## Mutation testing — why MSI is a stronger signal than line coverage

This is the testing chapter, so it is worth being blunt about a number the
industry over-trusts.

**Line coverage proves a line ran. It does not prove anything would notice if
that line were wrong.** A test that calls `Guardrails::tripped()` and asserts
nothing covers it 100 %. So does a test that asserts the wrong thing.

Mutation testing closes that gap by attacking the tests instead of the code.
[Infection](https://infection.github.io) rewrites the source — flips `>=` to
`>`, turns `+` into `-`, replaces a return value with `null`, deletes a
statement — and re-runs the suite against each mutant. If the suite still
passes, that mutation **survived**: the tests execute that line but do not
check it. The **MSI (Mutation Score Indicator)** is the percentage of mutants
killed, and it is much harder to game than a coverage percentage, because you
cannot raise it by writing more assertions about things that never vary.

This repo's bar is **MSI ≥ 85 %** on the pure logic, configured in
[`infection.json5`](../../../infection.json5) at the repo root:

```bash
# from the repo root
composer mutate            # php ~/.local/bin/infection.phar --threads=max
```

Why this example is a good place to see it work: the guardrails are
*comparisons*, and comparisons are exactly what mutation testing is best at.
Flip `$totalTokens >= Config::MAX_TOKENS` to `>` and a suite that only ever
tests "way over budget" will not notice — you would ship an off-by-one on a
spending cap. `GuardrailsTest` therefore tests each cap at
`MAX - 1`, `MAX` and `MAX + 1`, which is what kills that mutant. The same
applies to `DEGRADE_AT`: the breaker test asserts the threshold is inclusive
at *exactly* 75 %, not merely that it fires eventually.

The honest caveat: mutation testing is slow (it runs the suite once per
mutant), so it belongs in CI or a pre-release check, not in a save-hook. And
it says nothing about the tests you never wrote. It is a much better *floor*
than coverage, not a ceiling.

## Module layout

```
src/
├── Config.php                       # the four constants, the two base URLs, the model trio
├── Clock.php / MonotonicClock.php / FixedClock.php
├── ClientFactory.php                # builds the two stacks; they share only an API key
├── AgentFactory.php                 # the composition root
├── Tracing/
│   ├── Tracer.php                   # ~60 LOC: records + prints; the OTel substitute
│   ├── Span.php / SpanEvent.php / SpanStatus.php
├── Loop/
│   ├── Agent.php                    # the ReAct loop
│   ├── Guardrails.php               # the three caps + the breaker threshold
│   ├── Planner.php                  # one traced model call
│   ├── AgentClient.php              # the loop's seam
│   ├── OfflineAgentClient.php / OpenRouterAgentClient.php
│   └── ChatReply.php / Result.php / RunProgress.php
└── Verification/
    ├── Verifier.php                 # total verdict parsing
    ├── VerifierClient.php           # the verifier's seam — unrelated to the loop's
    ├── AnthropicClient.php          # the vendored micro-client
    ├── AnthropicVerifierClient.php  # + the offline-fallback arm
    ├── OfflineVerifierClient.php / VerifierClientFactory.php
    └── VerifierVerdict.php
bin/main.php                         # the CLI
tests/
├── Unit/                            # guardrails, budget, breaker, verifier, agent, tracing, tracer
├── Integration/                     # vendored client vs a Guzzle mock handler; the seam; the offline lane
├── Support/                         # scripted doubles and wiring (not test cases)
└── E2E/                             # bin/main.php in a child process; #[Group('live')] smoke test
```

## Prerequisites

- **PHP 8.3+** with the repo-root Composer dependencies installed. This example
  adds **no new dependency**: `openai-php/client` and `guzzlehttp/guzzle` are
  already at the root, and the Anthropic client and the tracer are vendored.
- An **OpenRouter** API key — https://openrouter.ai/keys — only to run live.

## Run offline

```bash
# from the repo root
php examples/ch14-observability-testing-economics/observable-agent/bin/main.php
php examples/ch14-observability-testing-economics/observable-agent/bin/main.php "List three primes under 20. End with FINAL: <list>."
```

No key, no network, no cost. Both roles get deterministic stubs, the trace
still prints, and the process exits 0:

```
[mode]  offline deterministic stubs
[loop]  offline stub | [verifier] offline stub (different family on purpose - see §14.6.2)

  [.] agent.plan (0.1ms) agent.iteration=0 gen_ai.system=openrouter ...
  [.] verifier.check (0.1ms) gen_ai.request.model=openai/gpt-4o-mini verifier.verdict=pass
[+] agent.execute (0.3ms) agent.goal_length=71 agent.decision=final_answer

--- result ---
{ "ok": true, "output": "...", "iterations": 1, "totalTokens": 61 }
```

The offline agent stub answers in one turn and always emits `FINAL:`. That is
the honest choice: it exercises the happy path end to end without pretending a
canned string is reasoning. The guardrail and breaker paths are exercised by
the test doubles, which can script token spend precisely.

## Run live (env vars)

```bash
cp examples/ch14-observability-testing-economics/observable-agent/.env.example \
   examples/ch14-observability-testing-economics/observable-agent/.env
$EDITOR examples/ch14-observability-testing-economics/observable-agent/.env   # set OPENROUTER_API_KEY
php examples/ch14-observability-testing-economics/observable-agent/bin/main.php
```

| Variable | Default | Meaning |
| -------- | ------- | ------- |
| `OPENROUTER_API_KEY` | *unset* | Unset or empty → both roles use offline stubs |
| `OPENROUTER_MODEL_PRIMARY` | `google/gemini-2.5-flash` | The loop's model |
| `OPENROUTER_MODEL_SMALL` | `google/gemini-2.5-flash-lite` | What the breaker degrades to |
| `OPENROUTER_MODEL_VERIFIER` | `openai/gpt-4o-mini` | Deliberately a different family |
| `RUN_LIVE_TESTS` | *unset* | Set to `1` (with a key) to run the `live` group |

Exit codes match the TypeScript original: `0` ok, `1` guardrail tripped or
verifier rejected, `99` unexpected error.

## Test

```bash
# from the repo root
php vendor/bin/phpunit --testsuite ch14
```

86 tests, fully offline and deterministic. No test waits for real time to
pass: the wall-clock guardrail is driven by advancing a `FixedClock`, so the
suite runs in under a second and cannot flake on a slow machine.

```bash
# live smoke test — one real run through both stacks
RUN_LIVE_TESTS=1 OPENROUTER_API_KEY=sk-or-... \
  php vendor/bin/phpunit --testsuite ch14 --group live

# mutation testing (see the section above)
composer mutate
```

**Coverage.** The pure logic — `Loop/` and `Verification/Verifier.php` and
`Tracing/` — is fully covered, including both arms of every guard and all four
verdict shapes. `OpenRouterAgentClient` and the two factories are thin wiring
and are covered only through their behaviour (offline/live selection, and the
fallback arm), which is the point Appendix E makes about not chasing 100 % on
adapters. Note that this machine's PHP build ships neither Xdebug nor PCOV, so
those figures are not machine-verified here — run `composer test:cov` on a box
with a coverage driver.

## Simplifications vs the TypeScript version

- **No OpenTelemetry, no Traceloop — a hand-rolled ~60-line tracer.** See
  *Observability in PHP* above. The span names, the attribute keys, the event
  name and the status semantics are all unchanged, so the trace *means* the
  same thing; only the exporter is missing. There is consequently no
  `OTEL_EXPORTER_OTLP_ENDPOINT` env var.
- **The tracer records as well as prints.** This is an addition, not a
  simplification: it is what lets §14.9.1's acceptance criterion (a) — "every
  step emits a span" — be an assertion instead of a claim. The TypeScript
  original has no test for its spans.
- **Synchronous, not `async`.** Each iteration depends on the previous one, so
  there is no concurrency to lose, and a sync port keeps the guard arithmetic —
  the part worth reading — undiluted.
- **The clock is injected.** The TypeScript passes an optional `now()`; here it
  is a constructor dependency and defaults to a **monotonic** clock rather than
  a wall clock, because a spending guard that an NTP step can move is not a
  guard.
- **`Guardrails` and `Planner` are extracted classes.** The TypeScript keeps
  both inline in `runAgent`. The behaviour and the ordering are identical; the
  split exists so the cap arithmetic can be tested at its boundaries (which is
  what kills the interesting mutants) and so the loop body stays readable in
  one pass.
- **A vendored Anthropic client instead of `@anthropic-ai/sdk`.** No official
  PHP SDK exists; ~70 lines of PSR-18 covers the one endpoint this example
  needs. The *split* it exists to preserve is described above and is if
  anything stronger here than in the original.
- **`Result` carries a `RunProgress` value object.** The TypeScript's five flat
  fields become four constructor arguments to respect this repo's parameter
  limit; `toArray()` reproduces the original JSON exactly — same keys, same
  order, same omission of the absent optional — because that JSON is what the
  book prints.
- **Offline is a first-class lane.** The TypeScript original throws without a
  key. Here both stacks fall back to deterministic stubs, and a key that the
  provider *rejects* lands in the same place.
- **Criterion (e) is not implemented, exactly as in the TypeScript original.**
  The GenAI attribute names are set by hand; there is no version-pinned
  dependency on an OTel semantic-conventions package, no
  `OTEL_SEMCONV_STABILITY_OPT_IN`, and no test regression-checking the emitted
  names against the current SemConv release. That is deliberate scope for a
  teaching example.

## Production notes

Where this would change at scale — none of it belongs in the smallest honest
version, but all of it is the next question:

- **The verifier should fail closed, not open.** Here a transport failure
  degrades to PASS, so a broken gateway cannot take the demo down. In
  production that is backwards: "we could not check this" is not the same
  claim as "we checked it and it was fine". Flip
  `AnthropicVerifierClient`'s fallback to a reject, and alert on the rate.
- **Budgets belong to a tenant, not to a process.** `MAX_TOKENS` here is
  per-run and in-memory. A real deployment meters per API key per window in
  something shared (Redis), because the interesting runaway is a thousand
  well-behaved runs, not one badly-behaved one.
- **Spans should go to a collector.** `Tracer::finish()` is the single choke
  point; point it at Langfuse or LangSmith over REST (above), or swap the whole
  class for `opentelemetry-php` and keep the call sites.
- **Sample, then aggregate.** Tracing every run is right at three spans a run
  and wrong at three million. Head-based sampling on the root span, with a
  forced keep on any run whose `Result.ok` is false, is the usual shape.
- **The breaker should consider more than tokens.** Degrading on budget alone
  ignores latency and provider error rate, which are the two signals that
  actually precede an incident.

## DDD note

This example is deliberately **not** modelled with tactical DDD. A ReAct loop
with three counters is an algorithm, not a bounded context, and dressing it up
as one would hide the arithmetic the chapter is about. Layering here mirrors
the TypeScript original's module split, with two namespaces (`Loop`,
`Verification`) that exist to make the §14.6.2 separation visible in the
directory tree.

## Cross-chapter ties

| Chapter | Connection |
| ------- | ---------- |
| Ch 3 `patterns-sampler` | The same `Llm` seam idea; here it grows spans, caps and a verifier. |
| Ch 5 `memory-data` | Its telemetry events are the data these spans carry at runtime. |
| Ch 7 `validation-reasoning-loop` | The Verifier Agent is the production form of that chapter's validate-and-retry gate. |
| Ch 15 `compliance-proxy` | Does this at the *network* layer — policy and breakers in a sidecar rather than in the loop. |

## License

MIT — see [LICENSE](../../../LICENSE).
