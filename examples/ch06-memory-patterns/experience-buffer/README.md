# experience-buffer

Chapter 6 — Perception and Cognitive Memory Patterns. PHP replica of
[`ch06-memory-patterns/experience-buffer`](https://github.com/andreibesleaga/agentic-ai-architectures/tree/main/examples/ch06-memory-patterns) in the
[TypeScript original](https://github.com/andreibesleaga/agentic-ai-architectures).

## What it demonstrates

A SumTree prioritized-replay experience buffer with JSON persistence. Direct 1:1 port of the TypeScript version, including its full test suite — no runtime dependencies beyond the Composer autoloader.

## Simplifications vs the TypeScript version

- None — trivial direct port, same as the Python replica.

## Status

Scaffold only — no implementation yet. This README documents the intended
shape; see [`PYTHON-PHP-REPLICATION-PLAN.md`](../../../../PYTHON-PHP-REPLICATION-PLAN.md)
§6 for the full port specification.

## Run offline (pending implementation)

```bash
# from the repo root, once implemented:
php examples/ch06-memory-patterns/experience-buffer/src/main.php
```

No API keys required — the offline-deterministic fallback path runs by
default (see the root README's Conventions section).

## Run live (pending implementation)

```bash
cp examples/ch06-memory-patterns/experience-buffer/.env.example examples/ch06-memory-patterns/experience-buffer/.env
# fill in real keys, then:
php examples/ch06-memory-patterns/experience-buffer/src/main.php
```

## Test (pending implementation)

```bash
vendor/bin/phpunit --testsuite ch06
```

Live tests (tagged `@group live`) are excluded by default; run them
explicitly with `vendor/bin/phpunit --group live` once real keys are set in
a local `.env`.

## Environment variables

None — this example has zero external dependencies.
