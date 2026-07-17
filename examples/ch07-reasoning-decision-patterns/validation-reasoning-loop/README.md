# validation-reasoning-loop

Chapter 7 — Reasoning and Decision Patterns. PHP replica of
[`ch07-reasoning-decision-patterns/validation-reasoning-loop`](https://github.com/andreibesleaga/agentic-ai-architectures/tree/main/examples/ch07-reasoning-decision-patterns) in the
[TypeScript original](https://github.com/andreibesleaga/agentic-ai-architectures).

## What it demonstrates

A propose → validate → score → execute → reflect reasoning loop. Vendors the Chapter 6 SumTree buffer into its own `src/Buffer.php` (byte-identical copy of `ch06-memory-patterns/experience-buffer/src/Buffer.php`, once implemented) — the same self-containment-over-workspace-dependency philosophy the TypeScript repo uses for `src/buffer.ts`.

## Simplifications vs the TypeScript version

- None beyond the vendoring itself, which matches the TypeScript version exactly.
- Optional OpenRouter call via Guzzle for the LLM-driven plan proposer; a deterministic scripted proposer runs offline so tests stay green without a key.

## Status

Scaffold only — no implementation yet. This README documents the intended
shape; see [`PYTHON-PHP-REPLICATION-PLAN.md`](../../../../PYTHON-PHP-REPLICATION-PLAN.md)
§6 for the full port specification.

## Run offline (pending implementation)

```bash
# from the repo root, once implemented:
php examples/ch07-reasoning-decision-patterns/validation-reasoning-loop/src/main.php
```

No API keys required — the offline-deterministic fallback path runs by
default (see the root README's Conventions section).

## Run live (pending implementation)

```bash
cp examples/ch07-reasoning-decision-patterns/validation-reasoning-loop/.env.example examples/ch07-reasoning-decision-patterns/validation-reasoning-loop/.env
# fill in real keys, then:
php examples/ch07-reasoning-decision-patterns/validation-reasoning-loop/src/main.php
```

## Test (pending implementation)

```bash
vendor/bin/phpunit --testsuite ch07
```

Live tests (tagged `@group live`) are excluded by default; run them
explicitly with `vendor/bin/phpunit --group live` once real keys are set in
a local `.env`.

## Environment variables

- `OPENROUTER_API_KEY` — Optional — enables the LLM-driven plan proposer.
- `OPENROUTER_MODEL` — Optional model override.
