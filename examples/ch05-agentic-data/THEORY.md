# Chapter 5 — The Agentic Data Stack

*Short orientation for the PHP port. Summarised in this repository's own words.*

## The core idea

An agent's data stack has three jobs: **normalise** what comes in, **validate** at every boundary,
and **remember** usefully. The validation point is that one validator is rarely right for both
edges — a model's output needs a schema rich enough to guide generation and to be fed back on
failure, while an internal telemetry firehose needs a cheap check that allocates nothing on the
happy path. And retrieval is not pure similarity: a memory is worth recalling because it is
relevant *and* recent *and* was marked important.

## How it applies to this chapter's example

`memory-data/` wires all three into one pipeline. `src/Ingestion/` normalises; `src/Validation/`
holds the two lanes — `ResearchBriefValidator` at the LLM edge and `FastTelemetryValidator` on the
firehose, with `SchemaTelemetryValidator` as an independently written second opinion the parity test
checks lane B against. `src/Memory/HybridMemoryVault.php` is the retrieval core, scoring

```
score = 0.70 x cosine + 0.20 x exp(-0.00005 x age_seconds) + 0.10 x (importance / 10)
```

That formula is printed in the book and is **hand-written in every port** — the chapter's production
version runs it as one pgvector query, and writing the arithmetic out is what makes the three
weights inspectable.

## The three ports side by side

| | TypeScript (original) | Python | PHP (this repo) |
| --- | --- | --- | --- |
| Generation + embedding | Vercel AI SDK (`ai` + `@ai-sdk/openai`): `generateObject`, `embed` | `openai` | `openai-php/client` |
| Structured output | `generateObject` compiles the schema *and* validates | explicit JSON schema + `pydantic` | explicit `response_format.json_schema` (`OpenAiLlm`) + `ResearchBriefValidator` |
| Lane A (LLM edge) | `zod` | `pydantic` | hand-written `Rule` / `RuleType` / `Bounds` / `RuleChecker` |
| Lane B (telemetry) | `valibot` | `pydantic` | hand-written `FastTelemetryValidator`, proven equal to `SchemaTelemetryValidator` |
| Hybrid vault | hand-written (`hybrid-vault.ts`) | hand-written (`hybrid_vault.py`) | hand-written (`HybridMemoryVault.php`) |
| Constants | ALPHA 0.70 / BETA 0.20 / GAMMA 0.10 / lambda 0.00005 | identical | identical (typed class constants) |
| Clock | `Date.now()` inline | injected | injected (`Clock` / `FixedClock`) |
| Offline mode | none — needs a key | canned briefs + seeded pseudo-embedding | canned briefs + `PseudoEmbedding` (same feature-hashing algorithm as Python) |
| Ids / metrics | `randomUUID()`, `Math.random()` | deterministic | UUIDv5 over (workflow, agent, sequence); metrics are functions of the sequence |

The genuinely interesting divergence is lane B. TypeScript makes the dual-validator argument by
using **two different libraries**; PHP makes it by writing **two independent implementations** and
adding a parity test that fails if they ever disagree — which is arguably the stronger form of the
same claim.
