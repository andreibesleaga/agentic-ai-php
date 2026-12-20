# archetype-arena (Chapter 10 — Team Archetypes)

PHP port of the TypeScript `ch10-team-archetypes/archetype-arena` sampler
(`agentic-ai-architectures/examples/ch10-team-archetypes/archetype-arena/`). Chapter 10 is a
theory chapter about the four canonical multi-agent topologies; this
sub-project makes that theory runnable: the same four topologies, over the
same shared ticket-triage workload, with a metrics comparison table.

## Product design

See [`docs/PRODUCT.md`](./docs/PRODUCT.md) for the unified PRD / SPEC / user stories / architecture for **archetype-arena**.

![Screenshot](./docs/screenshot.png)

## Architecture

Same topology as the TypeScript original — developer → CLI → the four archetype runners → the
shared agent primitive → the LLM seam → `MockLlm` (offline) or `OpenRouterLlm` (live).

**Context.**

![Context](./docs/context.png)

**Components** — the shared ticket fixture and agent primitive feeding all four archetype
modules, each reporting into `MetricsCollector`, all rolled up by `Compare`.

![Components](./docs/components.png)

**Runtime** — one `compare` run: for each archetype, a fresh `MetricsCollector`, then the
archetype's own resolution shape (hierarchical's classify→delegate→QA, consensus's
propose→vote, round-robin's rotation, blackboard's bid rounds→claim), ending in the metrics
table.

![Runtime](./docs/runtime.png)

## What it demonstrates

Four **team archetypes** (§10.1) implemented as plain control flow over one
visible LLM call each — no framework:

| Archetype | Class | Shape |
| --------- | ----- | ----- |
| Hierarchical / Boss-Worker | `src/Archetypes/Hierarchical.php` | Supervisor classifies + delegates to a specialist worker, then does a QA pass. |
| Consensus / Voting | `src/Archetypes/Consensus.php` | Three generalists independently propose; majority vote on category; a moderator breaks a 3-way tie. |
| Round-Robin / Dispatcher | `src/Archetypes/RoundRobin.php` | Deterministic, LLM-free rotation across a flat worker pool. |
| Peer-to-Peer / Blackboard | `src/Archetypes/Blackboard.php` | Specialists bid confidence per round; highest bidder claims; hard `maxRounds = 6` stop. |

All four run over the same fixture (`src/Tickets.php`): T1 trivial/account,
T2 hard/technical, T3 clear-cut/billing, T4 contested/retention — chosen so
no single archetype dominates (§10.4). `src/Compare.php` runs all four with a
fresh `MetricsCollector` each and prints the §10.5-style table:

```
| Archetype    | wall ms | LLM calls | coord calls | tokens | tickets resolved |
```

plus a closing note mapping the numbers back to §10.4 (hierarchical →
debuggable-but-bottlenecked, consensus → contested-ticket accuracy at 3x
cost, round-robin → throughput, blackboard → emergent fit with a hard
termination stop) and how to extend the run into the full §10.5 protocol.

The LLM seam (`src/Llm.php` + `LlmRequest`/`LlmResponse`/`Usage`,
`OpenRouterLlm`, `MockLlm`, `FallbackLlm`, `LlmFactory`, `Trace`/`Clock`/`SystemClock`/
`FixedClock`) is a self-contained, vendored copy — same shape and philosophy
as the rest of this repo's cross-chapter vendoring convention (ch07's copy
of the ch06 experience buffer). It adds **zero new dependencies**:
`OpenRouterLlm` reuses the root `openai-php/client` package pointed at
OpenRouter's OpenAI-compatible API, exactly like ch14.

## Module layout

```
src/
├── Llm.php                       # the LLM seam interface
├── LlmRequest.php / LlmResponse.php / Usage.php
├── MockLlm.php                   # offline, scripted, deterministic
├── OpenRouterLlm.php             # live, openai-php/client against OpenRouter
├── FallbackLlm.php               # key set but a call fails -> one stderr line, then the script
├── LlmFactory.php                # offline/live selection point
├── Agent.php / AskResult.php     # the one call+parse+retry-once primitive
├── Tickets.php / Ticket.php / TicketResolution.php / Resolution.php
├── Metrics.php / MetricsCollector.php
├── Clock.php / SystemClock.php / FixedClock.php
├── Archetypes/
│   ├── Hierarchical.php          # supervisor classify → delegate → QA (§10.1 boss-worker)
│   ├── Consensus.php             # 3 generalists propose (sequential) → vote → moderator
│   ├── RoundRobin.php            # deterministic LLM-free dispatch across a flat pool
│   └── Blackboard.php            # confidence-bid speaker selection, maxRounds hard stop
├── Compare.php                    # runs all four, renders the §10.5-style metrics table
└── Trace.php
bin/
└── main.php                       # CLI entry point
tests/
├── LlmTest.php
├── MetricsTest.php
├── ArchetypesTest.php
├── CompareTest.php
├── FallbackLlmTest.php            # a failed live call continues from the matching script entry
├── E2E/CliTest.php                # bin/main.php keyless, and with a key whose calls fail
└── E2E/SmokeTest.php              # #[Group('live')] — hierarchical over T1, live
```

## Prerequisites

- **PHP** ≥ 8.3 (the repository floor) with the repo-root Composer dependencies installed (`openai-php/client`, optionally `vlucas/phpdotenv`)
- An **OpenRouter** API key for live runs — https://openrouter.ai/keys (offline runs need no key at all)

```bash
cp .env.example .env
$EDITOR .env    # set OPENROUTER_API_KEY (only needed for live)
```

## Quick start

No API key needed — every archetype runs against a scripted, deterministic
`MockLlm`:

```bash
php bin/main.php               # compare all four (default)
php bin/main.php hierarchical  # one archetype, full trace
php bin/main.php consensus
php bin/main.php roundrobin
php bin/main.php blackboard
```

### Run live

Copy `.env.example` to `.env` and set `OPENROUTER_API_KEY` (in this
directory; it is picked up if `vlucas/phpdotenv` is installed and the
file is readable). Then run the same commands above; `bin/main.php` prints
`LIVE (OpenRouter)` instead of `offline (MockLlm)` and every LLM call goes to
`~google/gemini-flash-latest` (override via `OPENROUTER_MODEL*`). If a live call
fails (a bad key, no network), the run prints `live call failed (<exception
class>); continuing offline` on stderr and finishes from its script, so it
still exits 0. The defaults are OpenRouter's rolling aliases, which always point to the newest model of a family; the book prints `google/gemini-2.5-flash` and `google/gemini-2.5-pro`, which OpenRouter stopped serving in December 2026. Set the variable to pin a specific model.

## Run with a local model (Ollama)

You can run this example against a free model on your own machine, with no account and no cost. Ollama exposes an OpenAI-compatible endpoint, and `OPENROUTER_BASE_URL` points the client at it. The address must use https, or plain http to this machine only; any other address is refused, because the API key goes with every request.

```bash
ollama pull gemma3:4b
export OPENROUTER_BASE_URL=http://localhost:11434/v1
export OPENROUTER_API_KEY=ollama      # any non-empty value; Ollama ignores it
export OPENROUTER_MODEL=gemma3:4b OPENROUTER_MODEL_SMALL=gemma3:4b OPENROUTER_MODEL_FRONTIER=gemma3:4b
php examples/ch10-team-archetypes/archetype-arena/bin/main.php compare
```

A small local model is slower and less reliable than a hosted one. With `gemma3:4b`, `compare` finished all four archetypes in about six minutes (hierarchical and consensus were the slowest). Run on its own, `hierarchical` stopped with exit code 255 when the supervisor's quality check did not return a boolean twice in a row, and in `blackboard` every round was claimed by the same specialist. The measured runs are in [results/local-model-2026-12-19.md](../../../results/local-model-2026-12-19.md), and the failure patterns are in [docs/FAILURE-MODES.md](../../../docs/FAILURE-MODES.md#local-model). Live runs are never part of the test suite.

## Tests

```bash
# from the repo root
php vendor/bin/phpunit --testsuite ch10
```

Fully offline and deterministic (`MockLlm` + `FixedClock`, no wall-clock or
network dependence). The one exception, `tests/E2E/SmokeTest.php`, is tagged
`#[Group('live')]` — excluded by `phpunit.xml`'s default group exclusion —
and skips cleanly unless both `RUN_LIVE_TESTS=1` and `OPENROUTER_API_KEY` are
set:

```bash
RUN_LIVE_TESTS=1 OPENROUTER_API_KEY=sk-or-... \
  php vendor/bin/phpunit --testsuite ch10 --group live
```

## The metrics table

Sample offline run (`compare`, `MockLlm`, `SystemClock` — wall-ms varies run
to run, everything else is deterministic):

```
| Archetype    | wall ms | LLM calls | coord calls | tokens | tickets resolved |
| ------------ | ------- | --------- | ----------- | ------ | ---------------- |
| hierarchical |       2 |        12 |           8 |    956 |                4 |
| consensus    |       0 |        12 |           0 |   1318 |                4 |
| round-robin  |       0 |         4 |           0 |    370 |                4 |
| blackboard   |       0 |        20 |          16 |   2275 |                4 |
```

(Exact token counts depend on `MockLlm`'s `ceil(chars / 4)` estimate offline,
or real usage figures live — run it yourself to see the numbers for this
build.) Read across the row, not down a column: hierarchical's coordination
calls (8 = 4 classify + 4 QA) are the visible cost of its single arbitration
point; consensus's 12 LLM calls are three proposals per ticket (3x
resolution cost) bought for accuracy on the contested ticket T4;
round-robin's zero coordination calls are the cheapest dispatch possible,
at the price of no specialisation; blackboard's calls scale with
rounds x 4 specialists (the bidding chatter) in exchange for emergent,
LLM-only task claiming.

## What this hands-on demonstrates

- **One agent primitive, four topologies** — every archetype is built from
  the same `Agent::make(role, systemPrompt, llm)->ask()`; the *only* thing
  that differs between hierarchical, consensus, round-robin, and blackboard
  is the control flow wired around that primitive. See `src/Agent.php` +
  `src/Archetypes/*.php`.
- **The LLM seam as an offline/live switch** — `LlmFactory` picks `MockLlm`
  or `OpenRouterLlm` (behind `FallbackLlm`) from one env var; every archetype's `run()` call shape
  is identical either way. See `src/LlmFactory.php`.
- **Coordination cost made measurable** — `MetricsCollector::record()` tags
  every call as coordination or resolution, so the trade-offs §10.1 names in
  prose (bottleneck, 3x cost, zero coordination, bidding chatter) fall out of
  a table instead of being asserted. See `src/MetricsCollector.php`.
- **Honest sequential fan-out** — no in-process concurrency in PHP by
  default. This only actually differs from the TypeScript in **round-robin**,
  which is the one archetype that fans out with `Promise.all`; the TypeScript
  consensus archetype awaits its three proposers in a plain loop, so the PHP
  version matches it exactly. Either way the metrics table's `wall ms` column
  reports what really happened rather than pretending to be parallel. See
  `src/Archetypes/{Consensus,RoundRobin}.php`.
- **Manual JSON validation at the boundary, with a typed retry** — a failed
  parse feeds the schema error back to the model once before giving up,
  matching the TS zod / Python pydantic behaviour without a validation
  dependency. See `src/Agent.php`.

## Simplifications vs TypeScript

- **Sequential fan-out, not parallel.** The TS `round-robin.ts` uses
  `Promise.all` to run its workers concurrently (`consensus.ts` already
  awaits its proposers one by one). PHP has no cheap in-process
  concurrency (no event loop by default, and `curl_multi` is deliberately
  not introduced — it would add
  complexity the chapter isn't about), so this port runs the same fan-out
  **sequentially**. The vote-tally / rotation / bidding *logic* is
  byte-for-byte the same lesson as the TypeScript version; only wall-clock
  concurrency drops, and the metrics table's `wall ms` column reports that
  honestly rather than hiding it.
- **Manual validators instead of zod.** Structured output is validated by
  hand-written functions (`TicketResolution::fromArray()` and small
  per-archetype validators) instead of a schema library — the same "typed
  error fed back to the model on retry" behaviour (`Agent::ask()`), just
  without a validation dependency. This mirrors the rest of this repo's
  documented zod → manual-validator substitution (see
  [`KNOWN-DIFFERENCES.md`](../../../KNOWN-DIFFERENCES.md)).
- **No framework.** Same as the TypeScript original: no LangGraph/Agents-SDK/
  NeuronAI equivalent — the chapter's whole point is that these four
  archetypes are plain control flow over one visible LLM call each; a
  framework would hide exactly what's being taught.
- **Offline mock demonstrates mechanics, not model quality.** `MockLlm`'s
  scripted responses exercise the coordination logic (vote counting,
  rotation, bidding, classify+QA) deterministically; they are not a claim
  about how well a real model would triage these tickets.

## What is deliberately absent

- **Multi-trial statistics** — `Compare.php` runs each archetype once;
  N-trial averaging (§10.5) is the first named extension, not built here.
- **A strictly-sequential workload** — all four tickets are independently
  resolvable in any order; a workload with a real ordering dependency is out
  of scope.
- **An LLM-as-judge quality pass** — "tickets resolved" is a count, not a
  quality score; scoring `draftReply` against a rubric is named as a §10.5
  extension, not implemented.
- **Native tool-calling / function-calling APIs** — structured output is
  JSON-in-text + manual validators on purpose, matching the TS original's
  approach.
- **In-process concurrency** — no event loop, no `curl_multi`; fan-out is
  sequential by design (see Simplifications above).
- **A real ticketing-system integration** — `Tickets.php` is a fixed,
  four-row fixture, not a live queue/webhook consumer.

## Cross-chapter ties

| Chapter | Connection |
| ------- | ---------- |
| Ch 3 §3.2.3 "digital common sense" | `Agent::ask()`'s typed-error-fed-back retry-once is this pattern applied to schema validation. |
| Ch 4 Loop Pattern | Each archetype's per-ticket loop is a Plan-Act-Observe loop wired differently per topology. |
| Ch 7 vendored buffer (`ch07-reasoning-decision-patterns/validation-reasoning-loop/src/`) | Same cross-chapter vendoring convention as this project's self-contained LLM seam. |
| Ch 10 §10.2.1 Contractor Paradigm | Hierarchical's supervisor/specialist split is the Contractor Paradigm made runnable. |
| Ch 11 / Ch 12 A2A / MCP | Out of scope here; these archetypes are the coordination patterns those protocols would carry between agents. |
| Ch 14 (this repo) | Same `openai-php/client` → OpenRouter integration pattern as `OpenRouterLlm`. |
| TypeScript original | This project is a faithful port with one honest deviation (sequential fan-out); see `docs/PRODUCT.md` §7. |

## Prior art & further reading

Same survey as the TypeScript original's README (prior-art section):
Vercel AI SDK's workflow-patterns docs, `openai/openai-agents-js`
`examples/agent-patterns/`, `@langchain/langgraph-supervisor`/`-swarm`,
AutoGen AgentChat's team taxonomy (conceptual reference for ch10), and
OpenRouter's `@openrouter/agent` SDK. As of the TS survey, no known repo in
any language demonstrated all four archetypes side by side — this sampler
(and its Python/PHP replicas) fill that gap.

## License

MIT — see [LICENSE](../../../LICENSE).
