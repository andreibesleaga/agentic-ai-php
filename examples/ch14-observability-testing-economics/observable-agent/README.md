# observable-agent

Chapter 14 — Observability, Testing, Economics. PHP replica of
[`ch14-observability-testing-economics/observable-agent`](https://github.com/andreibesleaga/agentic-ai-architectures/tree/main/examples/ch14-observability-testing-economics) in the
[TypeScript original](https://github.com/andreibesleaga/agentic-ai-architectures).

## What it demonstrates

A ReAct agent wired to OpenRouter, with a `CircuitBreaker`, a `Verifier` (a different model family than the primary — Byzantine-consensus-style), and a `Result` type, plus hard guardrails and a token budget. Planned PHP approach: `openai-php/client` pointed at OpenRouter's OpenAI-compatible `base_uri`.

## Simplifications vs the TypeScript version

- A hand-rolled minimal console `Tracer`/`Span` (~60 LOC) replaces OpenTelemetry + Traceloop — the otel-php install is heavy for what this example needs; the substitution is stated here plainly.
- No OTLP exporter — spans print to the console only.

## Status

Scaffold only — no implementation yet. This README documents the intended
shape; see [`PYTHON-PHP-REPLICATION-PLAN.md`](../../../../PYTHON-PHP-REPLICATION-PLAN.md)
§6 for the full port specification.

## Run offline (pending implementation)

```bash
# from the repo root, once implemented:
php examples/ch14-observability-testing-economics/observable-agent/src/main.php
```

No API keys required — the offline-deterministic fallback path runs by
default (see the root README's Conventions section).

## Run live (pending implementation)

```bash
cp examples/ch14-observability-testing-economics/observable-agent/.env.example examples/ch14-observability-testing-economics/observable-agent/.env
# fill in real keys, then:
php examples/ch14-observability-testing-economics/observable-agent/src/main.php
```

## Test (pending implementation)

```bash
vendor/bin/phpunit --testsuite ch14
```

Live tests (tagged `@group live`) are excluded by default; run them
explicitly with `vendor/bin/phpunit --group live` once real keys are set in
a local `.env`.

## Environment variables

- `OPENROUTER_API_KEY` — Required for live runs (https://openrouter.ai/keys).
- `OPENROUTER_MODEL_PRIMARY` — Optional model override.
- `OPENROUTER_MODEL_SMALL` — Optional model override.
- `OPENROUTER_MODEL_VERIFIER` — Optional — deliberately a different model family.
