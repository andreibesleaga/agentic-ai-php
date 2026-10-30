# multi-agent-etl

Chapter 8 — The Kanban Pattern. PHP replica of
[`ch08-kanban-pattern/multi-agent-etl`](https://github.com/andreibesleaga/agentic-ai-architectures/tree/main/examples/ch08-kanban-pattern) in the
[TypeScript original](https://github.com/andreibesleaga/agentic-ai-architectures).

## What it demonstrates

The kanban multi-agent ETL rebuilt on the mandated [NeuronAI](https://www.neuron-ai.dev/) framework (`neuron-core/neuron-ai`): the four KaibanJS agents (Extraction Alpha/Beta, Transform Delta, QA Gamma) become NeuronAI `Agent`s wrapped in `Workflow` `Node`s connected by typed `Event`s; the fixture readers are NeuronAI `Tool`s; and the TS `externalValidationRequired → BLOCKED → validateTask(id)` cycle maps onto NeuronAI's native HITL primitive — `interrupt()` throwing `WorkflowInterrupt`, resumed by `workflowId` from the exact node. Same acceptance behavior as the TS original: `{taskResult:taskN}` context flow, blocked-then-approved validation, final payload with non-zero exit when empty, reconciliation check (grand total == sum of line items).

## Simplifications vs the TypeScript version

- KaibanJS has no PHP equivalent — this replica showcases NeuronAI's Workflow/Node/Event orchestration and its built-in HITL interrupt/resume, which map 1:1 onto the chapter's kanban lesson. The ASCII board render is a thin presenter over `WorkflowState`.
- Package-name note: NeuronAI lives at `neuron-core/neuron-ai` on Packagist (the old `inspector-apm/neuron-ai` name is abandoned after an org rename). It hard-depends on `inspector-apm/inspector-php` (observability client) — inert without `INSPECTOR_INGESTION_KEY`.
- No PdfSearch/Firecrawl tools — two NeuronAI `Tool`s read local fixtures (`samples/invoice.txt`, `samples/historical_pricing.csv`) instead.
- `playground_code.js` (the listing that runs in the KaibanJS web Playground) is not ported — it is JavaScript for that browser sandbox; `src/` carries the same team as a CLI.
- Offline mode uses NeuronAI's own `FakeAIProvider` test double (seeded with deterministic parses of the fixtures) so the reconciliation test always passes keyless; live mode swaps in the real OpenAI provider. This demonstrates board mechanics, not extraction quality — stated plainly, matching the book's own framing.

## Product design

See [`docs/PRODUCT.md`](./docs/PRODUCT.md) for the unified PRD / SPEC / user stories / architecture,
and [`../THEORY.md`](../THEORY.md) for the chapter idea and the TypeScript / Python / PHP comparison.

## Run offline

```bash
# from the repo root
php examples/ch08-kanban-pattern/multi-agent-etl/bin/main.php
```

No API keys required — the offline-deterministic path is the default (see the root README's
Conventions section). The run prints the ASCII board, the human-handover notice and the final
database payload, and exits `0`.

## Run live

```bash
cp examples/ch08-kanban-pattern/multi-agent-etl/.env.example examples/ch08-kanban-pattern/multi-agent-etl/.env
# set OPENAI_API_KEY, then:
php examples/ch08-kanban-pattern/multi-agent-etl/bin/main.php
```

## Test

```bash
# from the repo root
vendor/bin/phpunit --testsuite ch08
```

57 tests, keyless and offline. Live tests (tagged `#[Group('live')]`) are excluded by default; run
them explicitly once a real key is set:

```bash
RUN_LIVE_TESTS=1 OPENAI_API_KEY=sk-... vendor/bin/phpunit --testsuite ch08 --group live
```

## Environment variables

All optional; unset is the supported default.

| Variable | Required | Effect |
| -------- | :------: | ------ |
| `OPENAI_API_KEY` (or `VITE_OPENAI_API_KEY`) | No | Set it and every agent calls OpenAI through `FallbackProvider`; unset and the pipeline runs on `FixtureProvider` |
| `OPENAI_MODEL_EXTRACTION` | No | Extraction Alpha + Beta; default `gpt-4o-mini` (the TypeScript's own value) |
| `OPENAI_MODEL_REASONING` | No | Transform Delta + QA Gamma; default `gpt-4o` (the TypeScript's own value) |
| `FIRECRAWL_API_KEY` | No | Present in `.env.example` for parity with the TypeScript original's `.env`; no code here reads it |
| `ANTHROPIC_API_KEY` | No | Same — parity only; no code here reads it |
