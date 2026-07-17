# agent-console

Chapter 2 — Setting Up the Practitioner's Environment. PHP replica of
[`ch02-environment/agent-console`](https://github.com/andreibesleaga/agentic-ai-architectures/tree/main/examples/ch02-environment) in the
[TypeScript original](https://github.com/andreibesleaga/agentic-ai-architectures).

## What it demonstrates

A stdlib-only environment/env-check CLI: reports the PHP runtime version, checks required/optional environment variables are set, and optionally probes connectivity to a configured endpoint. Direct 1:1 port of the TypeScript version — no third-party dependencies.

## Simplifications vs the TypeScript version

- None of note — this is a trivial, direct port; the PHP version uses the Composer autoloader only, matching the TS version's zero-dependency stdlib approach.

## Status

Scaffold only — no implementation yet. This README documents the intended
shape; see [`PYTHON-PHP-REPLICATION-PLAN.md`](../../../../PYTHON-PHP-REPLICATION-PLAN.md)
§6 for the full port specification.

## Run offline (pending implementation)

```bash
# from the repo root, once implemented:
php examples/ch02-environment/agent-console/src/main.php
```

No API keys required — the offline-deterministic fallback path runs by
default (see the root README's Conventions section).

## Run live (pending implementation)

```bash
cp examples/ch02-environment/agent-console/.env.example examples/ch02-environment/agent-console/.env
# fill in real keys, then:
php examples/ch02-environment/agent-console/src/main.php
```

## Test (pending implementation)

```bash
vendor/bin/phpunit --testsuite ch02
```

Live tests (tagged `@group live`) are excluded by default; run them
explicitly with `vendor/bin/phpunit --group live` once real keys are set in
a local `.env`.

## Environment variables

- `ANTHROPIC_API_KEY` — Optional — checked for presence only, not called.
- `OPENAI_API_KEY` — Optional — checked for presence only, not called.
- `OPENROUTER_API_KEY` — Optional — checked for presence only, not called.
- `GOOGLE_API_KEY` — Optional — checked for presence only, not called.
