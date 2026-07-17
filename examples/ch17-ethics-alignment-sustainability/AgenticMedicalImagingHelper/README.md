# AgenticMedicalImagingHelper

Chapter 17 — Ethics, Alignment, Sustainability. PHP replica of
[`ch17-ethics-alignment-sustainability/AgenticMedicalImagingHelper`](https://github.com/andreibesleaga/agentic-ai-architectures/tree/main/examples/ch17-ethics-alignment-sustainability) in the
[TypeScript original](https://github.com/andreibesleaga/agentic-ai-architectures).

## What it demonstrates

A clean-architecture medical-imaging pipeline: per-image analysis, fan-out across a series, fan-in aggregation, then temporal-evolution synthesis, over Gemini Vision. Planned PHP approach: a manual `GraphOrchestrator` class exposing the same node names/edges as data (in place of LangGraph.js's `StateGraph` + `Send` fan-out), executing fan-out **sequentially** by default, with an optional `curl_multi` concurrent mode for live calls (off by default); GD for image resize/encode instead of `sharp`; the vendored `GeminiClient` for vision calls.

## Simplifications vs the TypeScript version

- No LangGraph.js — the hand-rolled `GraphOrchestrator` replaces `StateGraph`/`Send` fan-out; state-schema fields are list-append only, mirroring the reducer discipline the TS/Python versions use.
- Fan-out runs sequentially by default rather than concurrently; concurrency (via `curl_multi`) is opt-in for live calls only.
- Directory name kept **exactly** as `AgenticMedicalImagingHelper` (PascalCase) because the printed book references it by that name, even though every other example folder in this repo uses kebab-case.

## Status

Scaffold only — no implementation yet. This README documents the intended
shape; see [`PYTHON-PHP-REPLICATION-PLAN.md`](../../../../PYTHON-PHP-REPLICATION-PLAN.md)
§6 for the full port specification.

## Run offline (pending implementation)

```bash
# from the repo root, once implemented:
php examples/ch17-ethics-alignment-sustainability/AgenticMedicalImagingHelper/src/main.php
```

No API keys required — the offline-deterministic fallback path runs by
default (see the root README's Conventions section).

## Run live (pending implementation)

```bash
cp examples/ch17-ethics-alignment-sustainability/AgenticMedicalImagingHelper/.env.example examples/ch17-ethics-alignment-sustainability/AgenticMedicalImagingHelper/.env
# fill in real keys, then:
php examples/ch17-ethics-alignment-sustainability/AgenticMedicalImagingHelper/src/main.php
```

## Test (pending implementation)

```bash
vendor/bin/phpunit --testsuite ch17
```

Live tests (tagged `@group live`) are excluded by default; run them
explicitly with `vendor/bin/phpunit --group live` once real keys are set in
a local `.env`.

## Environment variables

- `GOOGLE_API_KEY` — Required for live runs (Google AI Studio key).
- `GEMINI_MODEL` — Optional model override.
- `MAX_CONCURRENCY` — Optional — max concurrent Gemini calls in live curl_multi mode.
- `LOG_LEVEL` — Optional — log verbosity.
