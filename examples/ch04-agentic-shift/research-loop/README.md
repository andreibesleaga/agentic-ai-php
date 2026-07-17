# research-loop

Chapter 4 — The Agentic Shift. PHP replica of
[`ch04-agentic-shift/research-loop`](https://github.com/andreibesleaga/agentic-ai-architectures/tree/main/examples/ch04-agentic-shift) in the
[TypeScript original](https://github.com/andreibesleaga/agentic-ai-architectures).

## What it demonstrates

An autonomous ReAct research loop (Thought → Act → Observe) with a mocked web-search tool and JSON-file checkpointing per thread id. Planned PHP approach: the vendored `AnthropicClient` micro-client drives `messages.create` with tool use; the same `loop`/`tools`/`checkpoint`/`main` module split as the TypeScript version.

## Simplifications vs the TypeScript version

- No framework — plain PHP classes and functions, mirroring the TS version's ~150-line loop.
- Tests use an injectable `FakeAnthropic` PHPUnit double instead of the real API, mirroring `tests/loop.test.ts`.

## Status

Scaffold only — no implementation yet. This README documents the intended
shape; see [`PYTHON-PHP-REPLICATION-PLAN.md`](../../../../PYTHON-PHP-REPLICATION-PLAN.md)
§6 for the full port specification.

## Run offline (pending implementation)

```bash
# from the repo root, once implemented:
php examples/ch04-agentic-shift/research-loop/src/main.php
```

No API keys required — the offline-deterministic fallback path runs by
default (see the root README's Conventions section).

## Run live (pending implementation)

```bash
cp examples/ch04-agentic-shift/research-loop/.env.example examples/ch04-agentic-shift/research-loop/.env
# fill in real keys, then:
php examples/ch04-agentic-shift/research-loop/src/main.php
```

## Test (pending implementation)

```bash
vendor/bin/phpunit --testsuite ch04
```

Live tests (tagged `@group live`) are excluded by default; run them
explicitly with `vendor/bin/phpunit --group live` once real keys are set in
a local `.env`.

## Environment variables

- `ANTHROPIC_API_KEY` — Required for live runs and live tests.
- `ANTHROPIC_MODEL` — Optional model override.
- `THREAD_ID` — Optional — generated per-run when unset.
- `CHECKPOINT_DIR` — Optional — checkpoint file directory.
