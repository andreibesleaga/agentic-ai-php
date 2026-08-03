# Memory Data — Product Design

> Companion document for **Chapter 5** of *Agentic AI Architectures* — PHP
> replica of the TypeScript original at
> [`agentic-ai-architectures/examples/ch05-agentic-data/memory-data`](https://github.com/andreibesleaga/agentic-ai-architectures/tree/main/examples/ch05-agentic-data/memory-data).
> The project's [`../README.md`](../README.md) carries the pattern table, the
> run/test instructions and the full list of deviations; this document is the
> unified product view.

## 1. Summary

A single end-to-end pipeline that makes three of Chapter 5's data-stack
patterns runnable in one pass:

1. **Ingestion (§5.2)** — a topic is normalised into a
   `NormalizedIngestionResult`, the one shape every backend returns.
2. **Validation (§5.3)** — the brief the model produces is checked at the LLM
   edge; the pipeline's own telemetry is checked on the firehose. Two lanes,
   two sets of economics, one proven-identical verdict.
3. **Memory (§5.4)** — each brief is embedded and stored in a
   `HybridMemoryVault`, then retrieved by a score that blends cosine
   similarity, exponential recency decay and an explicit importance weight.

It runs on PHP 8.3 against OpenAI (`gpt-4o-mini` for structured output,
`text-embedding-3-small` for vectors) through `openai-php/client`, and — by
default — against nothing at all: with no `OPENAI_API_KEY`, canned briefs and a
seeded pseudo-embedding produce byte-identical output on every run, with no
network call.

## 2. PRD

| Field | Specification |
| --- | --- |
| **Goal** | Show, in one runnable pipeline, why an agentic system's data plane needs a normalised ingestion contract, a schema at every probabilistic/deterministic boundary, and a retrieval score that is not similarity alone. |
| **Users** | A reader of Chapter 5 running the demo locally; the production target is a PHP service backed by pgvector. |
| **Inputs** | Three research topics (hard-coded, mirroring the TypeScript original) and one retrieval query. |
| **Outputs** | Per topic: the ingestion contract, the validated brief, one telemetry event, and the memory id it was stored under. Then one hybrid retrieval printing the three scoring terms for each hit. |
| **Non-goals** | A real vector store; a real ingestion backend (FireCrawl / LlamaParse); a retry loop on validation failure (that is Ch 7); durable telemetry transport (that is Ch 14). |
| **Acceptance** | (a) The vault reproduces the chapter's alpha/beta/gamma formula and decay constant exactly. (b) `RetrievedMemory` keeps its four published field names. (c) Two independently written telemetry validators agree on every payload. (d) The JSON schema sent to the model and the checks run on its reply come from one description. (e) *PHP addition:* the demo and the whole suite pass with no API key, no network and no clock dependence. |

> **Fidelity note.** (a)–(d) restate the manuscript's content for this port.
> (e) has no manuscript counterpart — it is this repo's keyless-green
> invariant.

## 3. SPEC — functional & non-functional

**Functional**

- `src/Ingestion/TopicIngestor::ingest()` — the simplified
  `AgenticIngestionOrchestrator`: slug, content type, markdown stub, extraction
  timestamp from the injected clock, metadata.
- `src/Validation/ResearchBriefSchema` — the brief contract as a `Rule` list,
  plus `jsonSchema()` compiling it into OpenAI strict structured-output form.
- `src/Validation/ResearchBriefValidator::validate()` — walks the rules,
  applies the `relatedTopics` default, throws `ValidationException` with every
  violation listed in a form the model can act on.
- `src/Validation/FastTelemetryValidator` / `SchemaTelemetryValidator` — the
  two telemetry lanes behind one `TelemetryValidator` interface.
- `src/Validation/TelemetryIngestor::ingest()` — validate, then hydrate; on
  failure record to `deadLetters()` and raise.
- `src/Memory/HybridMemoryVault` — `store()`, `retrieve()`, `size()`,
  `purge()`; the scoring expression in one private method.
- `src/Llm/Llm` + `OfflineLlm` / `OpenAiLlm` / `LlmFactory` — the three-arm
  seam. `OpenAiApi` / `SdkOpenAiApi` quarantine the SDK types to one class.
- `src/Agent/ResearchAgent::research()` — the pipeline, four steps, three
  telemetry events.
- `bin/main.php` — Phase 1 research/validate/store, Phase 2 hybrid retrieval;
  exits 0.

**Non-functional**

- PHP 8.3 floor; PHPStan level 9; PHPMD complexity ruleset; PSR-12.
- **Keyless-green:** the suite passes with no API key, no network, no Docker.
- **Deterministic:** no `time()`, `rand()` or `uniqid()` in logic or
  assertions. The clock is a constructor dependency; event ids are UUIDv5 over
  (workflow, agent, sequence); simulated CPU/memory figures are functions of
  the sequence number; the offline embedding is a pure function of its input.
- **No new dependency.** `openai-php/client` is already at the repo root, and
  there is no validation library.

**Out of scope**

- Vector-store adapters, embedding caches, batched embedding requests,
  learned importance, durable dead-letter transport, validation-failure retry.

## 4. User stories

1. *As a reader, I want to see why hybrid retrieval beats pure similarity, so
   that I understand what the chapter's SQL is actually doing.*
   - Given three stored briefs, when Phase 2 runs, each hit prints its cosine,
     its recency decay and the blended score, so the contribution of each term
     is visible rather than asserted.

2. *As a reader with no API key, I want the demo to run anyway, so that I can
   study the pipeline before deciding to spend money on it.*
   - Given `OPENAI_API_KEY` is unset, when `bin/main.php` runs, canned briefs
     and a seeded pseudo-embedding produce identical output every time, and the
     banner says which lane produced it.

3. *As an engineer, I want the cheap telemetry validator to be trustworthy, so
   that I can run it on the hot path.*
   - Given two independently written lanes, when the parity test runs, both
     must return identical error lists for 22 payloads — otherwise the build
     fails.

4. *As an engineer, I want the schema I send to the model and the checks I run
   on its reply to be the same description, so that they cannot drift.*
   - Given `ResearchBriefSchema::rules()`, when the request is built and when
     the reply is checked, both read that one list, and a test asserts the
     compiled schema and the rule list describe the same fields.

5. *As a maintainer, I want the book's constants protected, so that a
   well-meaning tune-up cannot silently contradict the printed page.*
   - Given `HybridScoringTest`, when alpha, beta, gamma or lambda changes, the
     suite fails with a message naming the term.

## 5. Architecture

```
bin/main.php
  │
  ├─ LlmFactory ──► OfflineLlm            (no key: canned brief + PseudoEmbedding)
  │                 OpenAiLlm ─► OpenAiApi ─► SdkOpenAiApi ─► openai-php/client
  │                     └─ on any failure ─► OfflineLlm        (third arm)
  │
  └─ ResearchAgent
       ├─ TopicIngestor ────────────► NormalizedIngestionResult      §5.2
       ├─ Llm::generateBrief ──┐
       │                       └─► ResearchBriefSchema ─► request     §5.3 lane A
       │                           ResearchBriefValidator ─► reply
       ├─ Llm::embed ──────────────► list<float>                      §5.4 input
       └─ TelemetryEmitter ───────► TelemetryIngestor
                                      └─ FastTelemetryValidator       §5.3 lane B
                                         (parity-checked against SchemaTelemetryValidator)

HybridMemoryVault  ◄── store(content, embedding, importance)          §5.4
                   ──► retrieve(query, limit) -> list<RetrievedMemory>
```

Dependencies point inward: `Memory/` and `Validation/` know nothing about the
LLM, the clock implementation or the environment. `Clock` is the only way time
enters the system, and `Llm` is the only way the network does.

## 6. Implementation map

| Chapter primitive (§) | Implementation |
| --- | --- |
| `NormalizedIngestionResult` contract (§5.2) | `src/Ingestion/NormalizedIngestionResult.php`, `IngestionSource.php`, `ContentType.php` |
| `AgenticIngestionOrchestrator` (§5.2) | `src/Ingestion/TopicIngestor.php` (simplified: the model generates the content) |
| LLM tool schema, zod's role (§5.3) | `src/Validation/ResearchBriefSchema.php` + `ResearchBriefValidator.php` |
| `AgentTelemetryEventSchema`, valibot's role (§5.3) | `src/Validation/FastTelemetryValidator.php` (+ `SchemaTelemetryValidator.php` as the parity control) |
| DLQ routing (§5.3) | `src/Validation/TelemetryIngestor.php` — `deadLetters()` |
| `AgentMemoryVault.retrieveRelevantContext` (§5.4) | `src/Memory/HybridMemoryVault.php` — one pass, then sort, then slice |
| alpha/beta/gamma hyperparameters (§5.4) | `HybridMemoryVault::ALPHA` / `BETA` / `GAMMA` / `DECAY_LAMBDA`, asserted in `tests/Unit/HybridScoringTest.php` |
| Embeddings (§5.4 input) | `src/Llm/SdkOpenAiApi::embed()` live; `src/Llm/PseudoEmbedding.php` offline |
| The offline/live switch (repo invariant) | `src/Llm/LlmFactory.php` |
| Determinism (repo invariant) | `src/Clock.php`, `FixedClock`, UUIDv5 event ids, sequence-derived metrics |

## 7. Deviations from the TypeScript original

The full, honest list is the README's *Simplifications vs the TypeScript
version* section. In brief: zod and valibot are replaced by a ~40-line schema
kernel and a hand-written checker, with the dual-lane lesson preserved and a
parity test added to justify it; `generateObject` is split into its two visible
halves; the clock is injected; `randomUUID()` and `Math.random()` become
deterministic functions of the event sequence; three field groups become nested
value objects to respect the repo's four-parameter limit (wire shapes
unchanged, and `RetrievedMemory` keeps its published four); the dead-letter
queue is a list rather than a `console.error`; and — new here — the offline
lane the TypeScript original does not have, since that version simply refuses
to run without a key.

## 8. Summary

This is the **PHP runnable port** of Chapter 5's data-stack patterns, kept
faithful where the numbers are printed in the book and simplified where a
dependency would have hidden the lesson. The extra lines over the manuscript
skeleton are types, comments, an injected clock, and the offline lane. It is
the smallest honest answer to "what does an agent's data plane actually
consist of": one ingestion contract, two boundaries with schemas, one scoring
expression — and a test suite that proves each of them without spending a cent.

## 9. References

- Manuscript: Ch 5 §5.2 (ingestion), §5.3 (schemas and the dual-validator
  boundary), §5.4 (the hybrid memory vault).
- Code: `src/`, `bin/main.php`, `tests/`.
- External: `openai-php/client` (chat completions with `response_format`,
  embeddings).
- Original: `agentic-ai-architectures/examples/ch05-agentic-data/memory-data`
  (TypeScript).
- Sibling port: Python replica at
  `agentic-ai-python/examples/ch05-agentic-data/memory-data`. The offline
  pseudo-embedding uses the same feature-hashing algorithm in both, so the two
  repos produce identical vectors for identical text.
