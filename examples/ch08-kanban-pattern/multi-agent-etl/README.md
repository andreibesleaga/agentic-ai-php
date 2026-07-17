# multi-agent-etl

Chapter 8 — The Kanban Pattern. PHP replica of
[`ch08-kanban-pattern/multi-agent-etl`](https://github.com/andreibesleaga/agentic-ai-architectures/tree/main/examples/ch08-kanban-pattern) in the
[TypeScript original](https://github.com/andreibesleaga/agentic-ai-architectures).

## What it demonstrates

The kanban multi-agent ETL rebuilt on the mandated [NeuronAI](https://www.neuron-ai.dev/) framework (`neuron-core/neuron-ai`): the four KaibanJS agents (Extraction Alpha/Beta, Transform Delta, QA Gamma) become NeuronAI `Agent`s wrapped in `Workflow` `Node`s connected by typed `Event`s; the fixture readers are NeuronAI `Tool`s; and the TS `externalValidationRequired → BLOCKED → validateTask(id)` cycle maps onto NeuronAI's native HITL primitive — `interrupt()` throwing `WorkflowInterrupt`, resumed by `workflowId` from the exact node. Same acceptance behavior as the TS original: `{taskResult:taskN}` context flow, blocked-then-approved validation, final payload with non-zero exit when empty, reconciliation check (grand total == sum of line items).

## Simplifications vs the TypeScript version

- KaibanJS has no PHP equivalent — instead of the previously planned from-scratch mini framework, this replica showcases NeuronAI's Workflow/Node/Event orchestration and its built-in HITL interrupt/resume, which map 1:1 onto the chapter's kanban lesson. The ASCII board render is a thin presenter over `WorkflowState`.
- Package-name note: NeuronAI lives at `neuron-core/neuron-ai` on Packagist (the old `inspector-apm/neuron-ai` name is abandoned after an org rename). It hard-depends on `inspector-apm/inspector-php` (observability client) — inert without `INSPECTOR_INGESTION_KEY`.
- No PdfSearch/Firecrawl tools — two NeuronAI `Tool`s read local fixtures (`samples/invoice.txt`, `samples/historical_pricing.csv`) instead.
- Offline mode uses NeuronAI's own `FakeAIProvider` test double (seeded with deterministic parses of the fixtures) so the reconciliation test always passes keyless; live mode swaps in the real OpenAI provider. This demonstrates board mechanics, not extraction quality — stated plainly, matching the book's own framing.

## Status

Scaffold only — no implementation yet. This README documents the intended
shape; see [`PYTHON-PHP-REPLICATION-PLAN.md`](../../../../PYTHON-PHP-REPLICATION-PLAN.md)
§6 for the full port specification.

## Run offline (pending implementation)

```bash
# from the repo root, once implemented:
php examples/ch08-kanban-pattern/multi-agent-etl/src/main.php
```

No API keys required — the offline-deterministic fallback path runs by
default (see the root README's Conventions section).

## Run live (pending implementation)

```bash
cp examples/ch08-kanban-pattern/multi-agent-etl/.env.example examples/ch08-kanban-pattern/multi-agent-etl/.env
# fill in real keys, then:
php examples/ch08-kanban-pattern/multi-agent-etl/src/main.php
```

## Test (pending implementation)

```bash
vendor/bin/phpunit --testsuite ch08
```

Live tests (tagged `@group live`) are excluded by default; run them
explicitly with `vendor/bin/phpunit --group live` once real keys are set in
a local `.env`.

## Environment variables

- `OPENAI_API_KEY` — API key for the KaibanJS-equivalent agents.
- `FIRECRAWL_API_KEY` — Unused offline; reserved for a live fetch tool.
- `ANTHROPIC_API_KEY` — Optional — only needed if an agent is switched to provider: anthropic.
