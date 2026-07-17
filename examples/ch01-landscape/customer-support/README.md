# customer-support

Chapter 1 — The Agentic AI Landscape. PHP replica of
[`ch01-landscape/customer-support`](https://github.com/andreibesleaga/agentic-ai-architectures/tree/main/examples/ch01-landscape) in the
[TypeScript original](https://github.com/andreibesleaga/agentic-ai-architectures).

## What it demonstrates

A simplified supervisor pattern built as a **minimal Laravel application using the official [`laravel/ai`](https://github.com/laravel/ai) SDK** (mandated): a `Supervisor` agent routes an inbound customer message to `Triage`/`Billing`/`Technical` worker agents via `laravel/ai`'s flagship sub-agent mechanism (`CanActAsTool` workers handed to the supervisor's `tools()`), with an `OrderLookupTool` backed by a seeded sqlite `Order` model and a hand-rolled HITL approval flow (`support:approve` artisan command) mirroring the TS manager approval gate. Entry point: `php artisan support:handle "message" --customer=CLT-001`. Offline determinism comes from `laravel/ai`'s first-class fakes (`Agent::fake()`, `assertPrompted()`, `preventStrayPrompts()`) plus a keyword-routing keyless path.

## Simplifications vs the TypeScript version

- This is a **from-scratch simplified redesign**, not a port: the original monorepo, Next.js 15 app, CopilotKit UI, MCP wiring, and `better-sqlite3` persistence are all dropped. Unlike the Python replica (plain classes), the PHP replica showcases Laravel + official Laravel AI libs per the author's mandate.
- **Nested-app exception:** this is the only chapter with its own `composer.json`/`vendor/`/`artisan`/`.env` (a real Laravel app can't share the repo-root autoloader). Tests run via `php artisan test` inside this directory, not the root `phpunit.xml`; CI has a dedicated step for it. The Laravel skeleton is stripped of all frontend assets (no Vite/JS/CSS) — CLI-first.
- `laravel/ai` is pre-1.0 (v0.9.x) — the version is pinned exact and the API re-verified before implementation.
- Deliberately no LangGraph-equivalent orchestration here — Chapter 17's `AgenticMedicalImagingHelper` is where graph orchestration gets its own example.

## Status

Scaffold only — no implementation yet. This README documents the intended
shape; see [`PYTHON-PHP-REPLICATION-PLAN.md`](../../../../PYTHON-PHP-REPLICATION-PLAN.md)
§6 for the full port specification.

## Run offline (pending implementation)

```bash
# from the repo root, once implemented:
php examples/ch01-landscape/customer-support/src/main.php
```

No API keys required — the offline-deterministic fallback path runs by
default (see the root README's Conventions section).

## Run live (pending implementation)

```bash
cp examples/ch01-landscape/customer-support/.env.example examples/ch01-landscape/customer-support/.env
# fill in real keys, then:
php examples/ch01-landscape/customer-support/src/main.php
```

## Test (pending implementation)

```bash
vendor/bin/phpunit --testsuite ch01
```

Live tests (tagged `@group live`) are excluded by default; run them
explicitly with `vendor/bin/phpunit --group live` once real keys are set in
a local `.env`.

## Environment variables

- `OPENROUTER_API_KEY` — Optional — enables LLM-driven routing. Unset uses the keyword table.
- `OPENROUTER_MODEL` — Optional model override.
