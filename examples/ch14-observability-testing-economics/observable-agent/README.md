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
                         gen_ai.request.model=~google/gemini-flash-latest
                         gen_ai.usage.input_tokens=18 gen_ai.usage.output_tokens=43
  [.] verifier.check     gen_ai.request.model=~openai/gpt-mini-latest verifier.verdict=pass
```

These are real OpenTelemetry spans: `open-telemetry/sdk` produces the
`SpanData`, and `src/Tracing/ConsoleSpanExporter.php` renders it. Spans export
when they **end**, so children appear before parents — that is the
`SimpleSpanProcessor`, not batching (the TypeScript original passes
`disableBatch: true` for exactly this reason).

Per §14.2.3 the privacy default is structural rather than a flag: only
metadata reaches a span — model id, token counts, the goal's *length*. Every
`setAttribute` / `addEvent` call in the example is in `Loop/Agent.php`,
`Loop/Planner.php` and `Verification/Verifier.php`, and none of them is passed a
prompt or a reply; auto-instrumentation, which is what would capture message
bodies without being asked, is not wired at all.
`TracingTest::no_span_ever_carries_message_content()` asserts it over span
attributes *and* event attributes.

## The two-client split (§14.6.2) — the thing not to simplify away

The Byzantine argument is that **a check which shares its failure modes with
the thing it checks is not a check**. If the verifier is the same client, the
same SDK and the same model as the loop, then whatever made the loop wrong is
free to make the verifier agree.

The TypeScript original anchors that at two layers: a different SDK
(`@anthropic-ai/sdk` vs `openai`) and a different model family
(a GPT mini model while the loop runs a Gemini Flash model). **This
port keeps the split and adds a third layer**, because PHP's type system can
enforce it:

| | Loop | Verifier |
| --- | --- | --- |
| Interface | `Loop\AgentClient` | `Verification\VerifierClient` — **unrelated type** |
| SDK | `openai-php/client` | `anthropic-ai/sdk` (official) |
| HTTP stack | the SDK's own transport | PSR-18, discovered independently |
| Wire protocol | OpenAI chat completions | Anthropic Messages |
| Base URL | `https://openrouter.ai/api/v1` | `https://openrouter.ai/api` (the SDK shape appends `/v1/messages`) |
| Default model | `~google/gemini-flash-latest` | `~openai/gpt-mini-latest` |
| Output cap | 1024 tokens | 200 tokens (a verdict is short) |

There is no object either role could accidentally share — not in production
(`ClientFactory` returns unrelated types) and not in the tests (the two
scripted doubles implement different interfaces). `ClientSeamTest` asserts it
directly. OpenRouter accepts the Anthropic Messages shape and dispatches to
whatever `model` names, including non-Claude models, which is how
`~openai/gpt-mini-latest` is reachable through an Anthropic-shaped request.

Both SDKs are the **official** ones: `anthropic-ai/sdk` is Anthropic's own PHP
SDK, and it is already a root dependency of this repo. It is adopted here
*behind* `Verification\VerifierClient` rather than in place of it — the port is
the offline-fallback seam, not an HTTP mock, so the verdict parser never
sees an SDK type and the three arms (no key → stub, key → real call, key that
fails → the same stub) stay where they are. Ch04 uses the same official SDK,
behind its own `MessagesClient` seam; in both places the wire protocol is
plumbing, so the maintained library wins.

## Observability in PHP — the real OpenTelemetry SDK

This example uses `open-telemetry/sdk` (a root dependency, pinned at `1.17.0`). The
pipeline is assembled in `src/Tracing/Tracer.php` and is the ordinary one:

```
TracerProvider → SimpleSpanProcessor → ConsoleSpanExporter (this example's)
```

`open-telemetry/sdk` needs **no PECL extension** for this. Manual spans, a
processor and an exporter are pure PHP; the extension is only required for
*auto*-instrumentation, which is the one piece with no PHP equivalent to the
TypeScript original's Traceloop — and with the three spans written by hand there
is nothing left for an auto-instrumentor to add. The Python port makes the same
call from the other side.

Two things a book example needs that the SDK's defaults do not give it, and how
each is solved without reaching for global state:

**1. The clock is injected — without `Clock::setDefault()`.** This repo's
determinism rule says time arrives through an injected `Clock`. OTel PHP's own
way to redirect its clock is `OpenTelemetry\API\Common\Time\Clock::setDefault()`,
which is static mutable state — precisely what this repo's rules forbid, and a
landmine in a test suite besides (one test's fake clock leaks into every later
test). It is also unnecessary: **every timestamp the SDK takes can be passed
explicitly.**

```php
// Tracer::start()
$otelSpan = $this->otel->spanBuilder($name)
    ->setParent($parent)
    ->setStartTimestamp($this->nowNanos())            // injected clock
    ->startSpan();

// Span::addEvent() / Span::end()
$this->otel->addEvent($name, $attributes, $this->tracer->nowNanos());
$this->otel->end($this->tracer->finish());            // finish() = pop + nowNanos()
```

So `Clock::setDefault()` is called nowhere in this example — not in `src/`, not
in `tests/` — and a `FixedClock` still produces spans whose durations are exact
to the millisecond. One wrinkle worth knowing: the SDK reads a start timestamp of
`0` as *"none supplied"* and substitutes its own clock, so `Tracer::nowNanos()`
never returns zero and `FixedClock` starts at 1 ms rather than at 0.

**2. Nesting is explicit.** The idiomatic way to parent a span is to activate
its scope and let the next `spanBuilder()` find the parent in the ambient
`Context`. That works, but it is process-wide implicit state: one missed
`detach()` and an unrelated span becomes a child. `Tracer` keeps the parent
context in a stack on the object and passes it to `setParent()`, which also
yields the nesting *depth* the console renderer needs — a `SpanData` carries its
parent's id, but not a level.

### Why a custom exporter rather than the SDK's `ConsoleSpanExporter`

The SDK's console exporter works, but it prints a JSON dump per span — trace
ids, resource attributes, scope, epoch nanoseconds. Right for a debugging tool,
wrong for a page in a book, where the reader has to take in the *shape* of a
trace at a glance. `src/Tracing/ConsoleSpanExporter.php` implements
`SpanExporterInterface` in about fifty lines and prints one indented line per
span. That is a better artifact to read than a hand-rolled tracer was, because
it is the SDK's actual extension point: the same seam ships spans to a
collector. Its `silent: true` mode records without printing — what the SDK's
`InMemoryExporter` does, kept in one class so that the recording the tests
assert against is the recording the CLI counts.

### What moving onto the SDK changed in the tests

Three assertions changed shape, and one is new. Nothing was dropped for
convenience:

| Was | Is now | Why |
| --- | --- | --- |
| `$span->depth` is 0 / 1 | `getParentSpanId()` equals the root's `getSpanId()` | A real span records a parent id; a nesting level was an artefact of the hand-rolled version. This is what a backend rebuilds the tree from. |
| an unfinished span reports duration `0.0` | an unfinished span is **not exported** | With the SDK an unfinished span has no `SpanData` at all — a stronger statement of the same idea. |
| `$span->attributes()['k']`, `$span->events()[0]->attributes` | `getAttributes()->get('k')`, `getEvents()[0]->getAttributes()->toArray()` | Same assertions, read off the SDK's types. |
| — | a child span prints indented under its parent | New: pins the console format that the depth handoff exists to produce. |

**Duration assertions were kept**, exactly because the clock is injected rather
than defaulted: `a_span_is_timestamped_from_the_injected_clock_not_from_otels_own`
still asserts `5.0` ms to the millisecond. Had the clock had to come from
`Clock::setDefault()`, these would have had to go — an assertion on wall-clock
duration is fragile — and the suite would have fallen back to structural checks
only.

### Sending spans somewhere real

- **OTLP** (Jaeger, Grafana Tempo, Phoenix, Datadog, and Langfuse's OTLP
  endpoint) lives in a *separate* package, `open-telemetry/exporter-otlp`, which
  this repo does not require and an example may not add. So the OTLP path here is
  a documented note rather than code: install that package, then pass
  `new SpanExporter(...)` to `Tracer` in place of the console one. Set
  `OTEL_EXPORTER_OTLP_ENDPOINT` without it and `bin/main.php` says so instead of
  pretending — the same shape as the Python port, which falls back to the console
  when its OTLP extra is missing.
- **Straight REST** is still the shortest path to a hosted LLM-observability
  product: [Langfuse](https://langfuse.com) and
  [LangSmith](https://smith.langchain.com) both expose plain HTTP ingestion, no
  exporter package needed, just a POST from the Guzzle you already have. Both are
  listed in `awesome-ai-php`. This is an *additional* option, not a substitute
  for OTel: it is a vendor API, so it does not port between backends the way an
  OTLP exporter does. Helicone is the other common answer for a PHP shop — it
  sits in front of the provider as a gateway, so it needs no client change at
  all, only a different base URL.

Either way the choke point is one class: implement `SpanExporterInterface`, or
construct `Tracer` with a different exporter. No call site in `Planner`,
`Verifier` or `Agent` moves.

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
composer mutate            # vendor/bin/infection --threads=max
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
│   ├── Tracer.php                   # TracerProvider + SimpleSpanProcessor; injects the clock
│   ├── ConsoleSpanExporter.php      # SpanExporterInterface: the readable trace format
│   ├── Span.php                     # thin adapter over API\SpanInterface
│   └── SpanStatus.php               # OTel status code → glyph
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
    ├── AnthropicVerifierClient.php  # anthropic-ai/sdk + the offline-fallback arm
    ├── VerifierClientFactory.php    # aims the SDK at OpenRouter; picks the lane
    ├── OfflineVerifierClient.php
    └── VerifierVerdict.php
bin/main.php                         # the CLI
tests/
├── Unit/                            # guardrails, budget, breaker, verifier, agent, tracing, tracer
├── Integration/                     # the SDK vs a Guzzle mock handler; the seam; the offline lane
├── Support/                         # scripted doubles and wiring (not test cases)
└── E2E/                             # bin/main.php in a child process; #[Group('live')] smoke test
```

## Prerequisites

- **PHP 8.3+** with the repo-root Composer dependencies installed. This example
  adds **no new dependency**: `openai-php/client`, `anthropic-ai/sdk`,
  `guzzlehttp/guzzle` and `open-telemetry/sdk` are all already at the root. No
  PECL extension is needed (see *Observability in PHP*).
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
  [.] verifier.check (0.1ms) gen_ai.request.model=~openai/gpt-mini-latest verifier.verdict=pass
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
| `OPENROUTER_MODEL_PRIMARY` | `~google/gemini-flash-latest` | The loop's model |
| `OPENROUTER_MODEL_SMALL` | `~anthropic/claude-haiku-latest` | What the breaker degrades to |
| `OPENROUTER_MODEL_VERIFIER` | `~openai/gpt-mini-latest` | Deliberately a different family |
| `RUN_LIVE_TESTS` | *unset* | Set to `1` (with a key) to run the `live` group |
| `OTEL_EXPORTER_OTLP_ENDPOINT` | *unset* | Recognised, not wired — prints a note that OTLP needs `open-telemetry/exporter-otlp`, then keeps the console exporter |

The defaults are OpenRouter's rolling aliases, which always point to the newest model of a family; the book prints `google/gemini-2.5-flash` and `google/gemini-2.5-pro`, which OpenRouter stopped serving in December 2026. Set the variable to pin a specific model.

Exit codes match the TypeScript original: `0` ok, `1` guardrail tripped or
verifier rejected, `99` unexpected error.

## Test

```bash
# from the repo root
php vendor/bin/phpunit --testsuite ch14
```

89 tests, fully offline and deterministic. No test waits for real time to
pass: the wall-clock guardrail is driven by advancing a `FixedClock`, and so are
the OpenTelemetry span timestamps, so the suite runs in about a second and
cannot flake on a slow machine.

```bash
# live smoke test — one real run through both stacks
RUN_LIVE_TESTS=1 OPENROUTER_API_KEY=sk-or-... \
  php vendor/bin/phpunit --testsuite ch14 --group live

# mutation testing (see the section above)
composer mutate
```

**Coverage.** The pure logic — `Loop/` and `Verification/Verifier.php` — is
fully covered, including both arms of every guard and all four verdict shapes.
`OpenRouterAgentClient` and the two factories are thin wiring
and are covered only through their behaviour (offline/live selection, and the
fallback arm), because this repo deliberately does not chase 100 % on
adapters. Measured with Xdebug path coverage (`--testsuite ch14
--coverage-text --path-coverage`): every `Loop/` class except
`OpenRouterAgentClient`, and every `Verification/` class, at 100 % of lines
and branches; in `Tracing/`, `Span` at 100 %, `Tracer` at 18 of 19 lines,
`ConsoleSpanExporter` at 33 of 35 branches and `SpanStatus` at 7 of 9.

## Simplifications vs the TypeScript version

- **OpenTelemetry yes, Traceloop no.** The spans are real: `open-telemetry/sdk`,
  a `TracerProvider`, a `SimpleSpanProcessor`. What is dropped is
  `@traceloop/node-server-sdk`, which auto-instruments the provider SDKs on
  construction and has no PHP equivalent — and with `agent.execute`,
  `agent.plan` and `verifier.check` written by hand there is nothing left for it
  to add. The Python port drops it for the same reason. Two deliberate
  deviations from the SDK's defaults, both argued in *Observability in PHP*: the
  timestamps come from an injected clock rather than OTel's global one, and the
  console format is this example's own exporter rather than the SDK's JSON one.
- **The exporter records as well as prints.** An addition, not a
  simplification: it is what lets §14.9.1's acceptance criterion (a) — "every
  step emits a span" — be an assertion instead of a claim. The TypeScript
  original has no test for its spans. The suite reads `SpanData` — names,
  attributes, status codes, parent span ids — so it asserts on what a collector
  would receive rather than on stdout.
- **`OTEL_EXPORTER_OTLP_ENDPOINT` is honoured as a message, not as a route.**
  OTLP export needs `open-telemetry/exporter-otlp`, a separate package this repo
  does not require; set the variable and `bin/main.php` tells you so rather than
  silently dropping spans. Python behaves the same way when its `otlp` extra is
  absent.
- **Synchronous, not `async`.** Each iteration depends on the previous one, so
  there is no concurrency to lose, and a sync port keeps the guard arithmetic —
  the part worth reading — undiluted.
- **The clock is injected.** The TypeScript passes an optional `now()`; here it
  is a constructor dependency and defaults to a **monotonic** clock rather than
  a wall clock, because a spending guard that an NTP step can move is not a
  guard. `MonotonicClock` reads the epoch once at construction and adds
  `hrtime()` deltas to it, so span timestamps are absolute values a backend can
  plot while the differences stay NTP-proof — the same trick OTel's own
  `SystemClock` uses, minus its static reference time.
- **`Guardrails` and `Planner` are extracted classes.** The TypeScript keeps
  both inline in `runAgent`. The behaviour and the ordering are identical; the
  split exists so the cap arithmetic can be tested at its boundaries (which is
  what kills the interesting mutants) and so the loop body stays readable in
  one pass.
- **`anthropic-ai/sdk` instead of `@anthropic-ai/sdk`** — the official SDK on
  both sides, so this is a translation rather than a simplification. It sits
  behind `Verification\VerifierClient` (the offline-fallback seam), which the TypeScript
  original does not have because it has no offline lane to fall back to. The
  one thing the port must not lose is the *split* described above, and it is if
  anything stronger here than in the original, because PHP's type system can
  enforce it.
- **`Result` carries a `RunProgress` value object.** The TypeScript's five flat
  fields become four constructor arguments to respect this repo's parameter
  limit; `toArray()` reproduces the original JSON exactly — same keys, same
  order, same omission of the absent optional — because that JSON is what the
  book prints.
- **Offline is a first-class lane.** The TypeScript original throws without a
  key. Here both stacks fall back to deterministic stubs, and a key that the
  provider *rejects* lands in the same place.
- **Criterion (e) is not implemented, exactly as in the TypeScript original.**
  The GenAI attribute names are set by hand as string literals. `open-telemetry/
  sem-conv` is installed (the SDK depends on it) and does ship `TraceAttributes`
  constants, but this example does not pin a SemConv version, sets no
  `OTEL_SEMCONV_STABILITY_OPT_IN`, and has no test regression-checking the
  emitted names against the current release. Literals also keep the attribute
  names visible on the page, which is the point of printing them in a book.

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
- **Spans should go to a collector.** The pipeline is already the real one, so
  this is a constructor argument: install `open-telemetry/exporter-otlp` and
  hand `Tracer` an OTLP exporter instead of the console one, or write a
  `SpanExporterInterface` that POSTs to Langfuse or LangSmith. Add a
  `BatchSpanProcessor` at that point — the simple one is right for a demo and
  wrong for a service.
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
