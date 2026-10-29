# memory-data (Chapter 5 — The Agentic Data Stack)

PHP replica of
[`ch05-agentic-data/memory-data`](https://github.com/andreibesleaga/agentic-ai-architectures/tree/main/examples/ch05-agentic-data/memory-data)
from the [TypeScript original](https://github.com/andreibesleaga/agentic-ai-architectures).

Chapter 5 argues that the interesting part of an agentic system is not the
model, it is the **data plumbing around it**: how source material is
normalised, where schemas sit, and how an agent decides which of its memories
are worth recalling. This example makes all three runnable in one pass, with
no database, no vector store and no API key.

## What it demonstrates

| § | Pattern | Where it lives |
| - | ------- | -------------- |
| 5.2 | **Normalised ingestion** — every backend, however different, returns one `NormalizedIngestionResult`, so nothing downstream knows which one ran | `src/Ingestion/` |
| 5.3 | **The dual-validator boundary** — a schema at every seam between a probabilistic component and a deterministic one, with two lanes chosen for two different economics | `src/Validation/` |
| 5.4 | **The hybrid memory vault** — retrieval scored by relevance *and* recency *and* explicit importance, not by similarity alone | `src/Memory/` |

### The hybrid score (§5.4)

The chapter's production version runs this as one pgvector query inside
PostgreSQL. `HybridMemoryVault` replaces the SQL with pure PHP and keeps the
arithmetic identical:

```
score = alpha x cosine_similarity(query, memory)      alpha = 0.70   semantic relevance
      + beta  x exp(-0.00005 x age_in_seconds)        beta  = 0.20   temporal recency
      + gamma x (importance / 10)                     gamma = 0.10   explicit importance
```

Those five numbers are printed in the book, so `tests/Unit/HybridScoringTest.php`
asserts them literally: if someone "tunes" alpha, the build fails and the book
and the code are known to disagree.

### The dual-validator boundary (§5.3)

The TypeScript original runs **two validation libraries on purpose** — zod at
the LLM edge, valibot on the telemetry firehose — because the two boundaries
have genuinely different economics. PHP has neither library, and the port plan's
documented choice is a hand-written validator rather than a new dependency. The
*duality* is what carries the lesson, so it survives:

| Lane | Boundary | Shape | Why |
| ---- | -------- | ----- | --- |
| **A** — `ResearchBriefValidator` over `ResearchBriefSchema` | LLM output, a few objects a minute | The contract written once as a `Rule` list. The same list compiles into the request's `response_format.json_schema` **and** checks the reply. | This is zod's real trick: one description used at *both* ends of the boundary, so they cannot drift. Constrain the decoder, then check it anyway. |
| **B** — `FastTelemetryValidator` | Telemetry, thousands of events a second | Guard clauses written longhand. No rule objects constructed, no table walked, nothing allocated when the event is valid. | Valibot's pitch is "under 1 KB, cheap enough for the firehose". The honest PHP analogue of that pitch is *no validation machinery at all*. |

The cheap lane is only safe because of `tests/Unit/TelemetryLaneParityTest.php`:
a third validator, `SchemaTelemetryValidator`, describes the same telemetry
contract declaratively, and the test asserts that both lanes accept and reject
**exactly** the same events with **exactly** the same messages, across 22
payloads. If either drifts, the build fails and one of them is wrong.

## Module layout

```
src/
├── Clock.php / SystemClock.php / FixedClock.php   # injectable clock; no wall clock in logic or tests
├── MemoryDataException.php                        # marker interface for this example's failures
├── Ingestion/
│   ├── ContentType.php / IngestionSource.php
│   ├── NormalizedIngestionResult.php              # the §5.2 contract
│   └── TopicIngestor.php                          # the simplified AgenticIngestionOrchestrator
├── Validation/
│   ├── Rule.php / RuleType.php / Bounds.php / RuleChecker.php   # the ~40-line schema kernel
│   ├── ResearchBriefSchema.php                    # the contract as data -> JSON Schema + checks
│   ├── ResearchBriefValidator.php                 # lane A: the LLM edge
│   ├── Values.php                                 # checked payload -> typed value object
│   ├── ResearchBrief.php / BriefClassification.php / Category.php
│   ├── TelemetryValidator.php                     # the lane B interface
│   ├── FastTelemetryValidator.php                 # lane B: hand-written, hot path
│   ├── SchemaTelemetryValidator.php               # the independent lane the parity test uses
│   ├── TelemetryIngestor.php                      # validate -> hydrate, or dead-letter
│   └── AgentTelemetryEvent.php / EventIdentity.php / AgentMetrics.php / EventType.php
├── Memory/
│   ├── CosineSimilarity.php                       # the alpha term
│   ├── HybridMemoryVault.php                      # the pure core: alpha/beta/gamma
│   └── MemoryEntry.php / MemoryStamp.php / RetrievedMemory.php
├── Llm/
│   ├── Llm.php / OfflineLlm.php / OpenAiLlm.php / LlmFactory.php   # the three-arm seam
│   ├── GeneratedBrief.php                         # what the seam returns: brief + tokens + live flag
│   └── PseudoEmbedding.php                        # deterministic seeded stand-in embedding
└── Agent/
    ├── ResearchAgent.php                          # ingest -> generate -> embed -> telemetry
    ├── OfflineBriefs.php                          # the canned briefs the offline lane hands back
    └── ResearchResult.php
bin/main.php                                       # the CLI demo
tests/
├── Unit/                                          # pure logic, no I/O
├── Integration/                                   # the seam and the pipeline against scripted doubles
├── Support/                                       # test wiring (not test cases)
└── E2E/SmokeTest.php                              # #[Group('live')], excluded by default
```

## Prerequisites

- **PHP 8.3+** with the repo-root Composer dependencies installed. This example
  adds **no new dependency** — `openai-php/client` is already at the root, and
  there is no validation library to install.
- An **OpenAI** API key — only to run live. Offline is the default and needs
  nothing.

## Run offline

```bash
# from the repo root
php examples/ch05-agentic-data/memory-data/bin/main.php
```

No key, no network, no cost. Phase 1 researches three topics through the full
pipeline and stores each brief in the vault; Phase 2 runs one hybrid retrieval
and prints the three scoring terms so you can see *why* a memory won:

```
  #1  Score: 0.4663
       cosine=0.2662  recency=1.0000
       "vector databases and semantic search: Vector databases store high-dimensional embeddings a..."
```

That ranking is not an accident of hashing. The offline briefs carry real
content, and the query *"hybrid memory scoring with recency decay"* genuinely
overlaps the first brief's vocabulary most.

## Run live (env vars)

```bash
cp examples/ch05-agentic-data/memory-data/.env.example \
   examples/ch05-agentic-data/memory-data/.env
$EDITOR examples/ch05-agentic-data/memory-data/.env    # set OPENAI_API_KEY
php examples/ch05-agentic-data/memory-data/bin/main.php
```

The banner switches to `Lane: LIVE via OpenAI`, briefs come from `gpt-4o-mini`
under a strict JSON schema, and vectors come from `text-embedding-3-small`.
Everything else is the same code.

| Variable | Default | Meaning |
| -------- | ------- | ------- |
| `OPENAI_API_KEY` | *unset* | Unset, empty, or rejected → the deterministic offline lane |
| `OPENAI_MODEL` | `gpt-4o-mini` | Chat model for structured output |
| `OPENAI_EMBEDDING_MODEL` | `text-embedding-3-small` | 1536-dim; the pseudo-embedding matches |
| `RUN_LIVE_TESTS` | *unset* | Set to `1` (with a key) to run the `live` group |

## Test

```bash
# from the repo root
php vendor/bin/phpunit --testsuite ch05
```

147 tests, fully offline and deterministic: every timestamp comes from a
`FixedClock`, every vector from the seeded `PseudoEmbedding`, every model reply
from a scripted double. Nothing reads the wall clock, the network, or a
random number generator.

```bash
# live smoke test — one real generation, one real embedding
RUN_LIVE_TESTS=1 OPENAI_API_KEY=sk-... \
  php vendor/bin/phpunit --testsuite ch05 --group live
```

**Coverage.** `src/Memory/` is the pure core of this example and is held to
100 % line and branch coverage — every method, every guard, both arms of the
zero-norm branch and of the dimension-mismatch throw. Everything above it is
covered too — `OpenAiLlm` included, because `openai-php/client` ships its own
`ClientFake`, so the live lane is exercised without a socket. The one deliberate
exception is the `\LogicException` guards in `Values`, which are
unreachable-by-construction invariant checks rather than error paths. Chasing
those would produce tests that assert a mock was called. Measured with
Xdebug path coverage (`--testsuite ch05 --coverage-text --path-coverage`):
every class in `src/Memory/` at 100 % of lines and branches; every other
class at 100 % of lines except `Values`, `SchemaTelemetryValidator` (25 of 26)
and `TelemetryIngestor` (23 of 24).

## Simplifications vs the TypeScript version

- **No zod, no valibot — a hand-written schema kernel instead.** `Rule`,
  `RuleType`, `Bounds` and `RuleChecker` are about forty lines together and
  cover exactly the checks this chapter needs. That is the port plan's
  documented choice: the boundary is the lesson, not the size of the library
  guarding it. The *duality* the TypeScript original demonstrates is preserved
  (see the table above) rather than reduced to a single validator, and the
  parity test proves the two lanes agree.
- **`generateObject` is written out.** The Vercel AI SDK helper does two things
  at once — compile the schema into the request, and validate the reply. PHP
  has no equivalent, so `OpenAiLlm` does the first (the schema goes out as
  `response_format.json_schema`) and `ResearchBriefValidator` does the second.
  The reader sees both halves, which is arguably an improvement for a book.
- **Offline is a first-class lane.** The TypeScript original simply fails
  without a key. This port ships canned briefs and a deterministic
  pseudo-embedding, so the demo and the entire suite run keyless. A key that
  the provider *rejects* lands in exactly the same place.
- **The pseudo-embedding is lexical, not semantic.** "Car" and "automobile"
  share only incidental trigrams here, where a real embedding would put them
  next to each other. That is the honest limit of running this without a key,
  and it is why the offline briefs are written with overlapping vocabulary.
- **Deterministic ids and metrics.** `randomUUID()` becomes a UUIDv5 over
  (workflow, agent, sequence) — still a well-formed UUID, but reproducible.
  `Math.random()` CPU and memory figures become functions of the sequence
  number. Both are simulated in the original too; this port just stops
  pretending they are measurements.
- **The clock is injected.** The TypeScript calls `Date.now()` inline in the
  vault; here it arrives through `Clock`, which is what lets the decay term be
  tested against fixed past timestamps instead of approximated.
- **Three constructor groupings.** `IngestionSource`, `MemoryStamp` and
  `BriefClassification` group fields the TypeScript keeps flat, to stay inside
  this repo's four-parameter limit. The wire shapes are unchanged — the
  telemetry and brief JSON that crosses the boundary is byte-identical to the
  TypeScript's — and `RetrievedMemory` keeps its four published field names
  exactly (`entry`, `hybridScore`, `cosineSimilarity`, `recencyDecay`).
- **The DLQ is a list, not a `console.error`.** `TelemetryIngestor::deadLetters()`
  records what was dropped instead of printing it, which is both closer to what
  a real dead-letter queue does and testable.

## Production notes

How this would change at scale — none of it belongs in a 60-line teaching
example, but all of it is where the next question leads:

- **The vault would not be an array.** The chapter's own answer is pgvector:
  the same alpha/beta/gamma expression becomes an `ORDER BY` clause, the cosine
  term becomes an HNSW index probe, and `retrieve()` stops loading every memory
  into PHP. The scoring *logic* is unchanged — that is the point of keeping it
  in one pure method here. `awesome-ai-php` lists PHP clients for the usual
  vector stores; none is needed for an in-memory demo, and adding one would
  hide the formula.
- **Embeddings would be cached and batched.** One HTTP round trip per memory is
  fine for three topics and ruinous for three million. `POST /v1/embeddings`
  takes an array; a content-hash cache in front of it removes most calls
  entirely.
- **The importance term would be learned, not assigned.** Here importance is
  `round(confidence * 10)`. In production it is usually a feedback signal —
  was this memory actually used, and did the run succeed?
- **The DLQ would be a real queue.** A list in memory is a teaching stand-in
  for a durable topic with a replay job and an alert on depth.
- **Validation failures would be fed back to the model.** The message format is
  already designed for it (`field: problem | field: problem`); this example
  throws instead of retrying because a retry loop is chapter 7's subject, not
  chapter 5's.

## DDD note

This example is deliberately **not** modelled with tactical DDD. The vault is
an algorithm and the validators are boundary checks; calling them a bounded
context would be cargo cult. `Domain`/`Application`/`Infrastructure` layering
appears in this repo where the domain earns it (ch15, ch17) — here the layout
mirrors the TypeScript original's flat module split instead.

## Cross-chapter ties

| Chapter | Connection |
| ------- | ---------- |
| Ch 3 `patterns-sampler` | Same `Llm` seam idea, one call at a time; ch05 adds structured output and embeddings to it. |
| Ch 6 `experience-buffer` | The other memory structure: prioritised replay by TD-error, where ch05 prioritises by relevance/recency/importance. |
| Ch 7 `validation-reasoning-loop` | Turns a validation failure into a retry instead of an exception. |
| Ch 14 `observable-agent` | Where the telemetry events of §5.3 grow into spans and hard budget guards. |

## License

MIT — see [LICENSE](../../../LICENSE).
