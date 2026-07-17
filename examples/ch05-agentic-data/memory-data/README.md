# memory-data

Chapter 5 — The Agentic Data Stack. PHP replica of
[`ch05-agentic-data/memory-data`](https://github.com/andreibesleaga/agentic-ai-architectures/tree/main/examples/ch05-agentic-data) in the
[TypeScript original](https://github.com/andreibesleaga/agentic-ai-architectures).

## What it demonstrates

`HybridMemoryVault`: cosine similarity + exponential recency decay (`exp(-0.00005*age)`) + importance-weighted retrieval, ported exactly including the alpha=0.70/beta=0.20/gamma=0.10 constants and the `RetrievedMemory` shape, plus a structured extraction step and an embeddings step. Planned PHP approach: `openai-php/client` for chat + embeddings; JSON-schema response format for structured extraction.

## Simplifications vs the TypeScript version

- A single hand-rolled manual validator function replaces the TypeScript version's Zod + Valibot dual-validation demo (documented reduction — one schema library's worth of checking, not two).
- Offline mode uses a deterministic pseudo-embedding (seeded hash) instead of real OpenAI embeddings, so vault tests stay stable without a key.
- Vault decay logic takes an injectable `now` for deterministic decay tests.

## Status

Scaffold only — no implementation yet. This README documents the intended
shape; see [`PYTHON-PHP-REPLICATION-PLAN.md`](../../../../PYTHON-PHP-REPLICATION-PLAN.md)
§6 for the full port specification.

## Run offline (pending implementation)

```bash
# from the repo root, once implemented:
php examples/ch05-agentic-data/memory-data/src/main.php
```

No API keys required — the offline-deterministic fallback path runs by
default (see the root README's Conventions section).

## Run live (pending implementation)

```bash
cp examples/ch05-agentic-data/memory-data/.env.example examples/ch05-agentic-data/memory-data/.env
# fill in real keys, then:
php examples/ch05-agentic-data/memory-data/src/main.php
```

## Test (pending implementation)

```bash
vendor/bin/phpunit --testsuite ch05
```

Live tests (tagged `@group live`) are excluded by default; run them
explicitly with `vendor/bin/phpunit --group live` once real keys are set in
a local `.env`.

## Environment variables

- `OPENAI_API_KEY` — Required for live LLM calls and embeddings.
