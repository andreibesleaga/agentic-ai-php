# eco-pharma-redesigner

Chapter 1 — The Agentic AI Landscape. PHP replica of
[`ch01-landscape/eco-pharma-redesigner`](https://github.com/andreibesleaga/agentic-ai-architectures/tree/main/examples/ch01-landscape) in the
[TypeScript original](https://github.com/andreibesleaga/agentic-ai-architectures).

## What it demonstrates

A one-shot Gemini Vision analysis of an eco-pharma packaging redesign brief: an inline base64 product image plus a text prompt goes to Gemini, and the response is parsed into a structured JSON analysis. Planned PHP approach: the vendored `GeminiClient` micro-client (plain HTTPS, no official Google PHP SDK exists) posts the multimodal `generateContent` request.

## Simplifications vs the TypeScript version

- No Next.js/Vercel AI SDK front end — this is a single-shot CLI script, not a web UI.
- Offline mode returns a canned analysis JSON fixture instead of calling Gemini; no test ever depends on a live model response.

## Status

Scaffold only — no implementation yet. This README documents the intended
shape; see [`PYTHON-PHP-REPLICATION-PLAN.md`](../../../../PYTHON-PHP-REPLICATION-PLAN.md)
§6 for the full port specification.

## Run offline (pending implementation)

```bash
# from the repo root, once implemented:
php examples/ch01-landscape/eco-pharma-redesigner/src/main.php
```

No API keys required — the offline-deterministic fallback path runs by
default (see the root README's Conventions section).

## Run live (pending implementation)

```bash
cp examples/ch01-landscape/eco-pharma-redesigner/.env.example examples/ch01-landscape/eco-pharma-redesigner/.env
# fill in real keys, then:
php examples/ch01-landscape/eco-pharma-redesigner/src/main.php
```

## Test (pending implementation)

```bash
vendor/bin/phpunit --testsuite ch01
```

Live tests (tagged `@group live`) are excluded by default; run them
explicitly with `vendor/bin/phpunit --group live` once real keys are set in
a local `.env`.

## Environment variables

- `GOOGLE_API_KEY` — Required for live runs (Google AI Studio key).
- `GEMINI_MODEL` — Optional model override.
