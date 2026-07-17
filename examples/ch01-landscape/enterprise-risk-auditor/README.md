# enterprise-risk-auditor

Chapter 1 — The Agentic AI Landscape. PHP replica of
[`ch01-landscape/enterprise-risk-auditor`](https://github.com/andreibesleaga/agentic-ai-architectures/tree/main/examples/ch01-landscape) in the
[TypeScript original](https://github.com/andreibesleaga/agentic-ai-architectures).

## What it demonstrates

A sequential CLI risk-audit pipeline: web search (Tavily) → page fetch (Firecrawl) → LLM risk summary. Planned PHP approach: Guzzle HTTP calls for Tavily/Firecrawl and a vendored LLM client for the final summary step, replacing the TypeScript version's Next.js app plus LangGraph.js graph.

## Simplifications vs the TypeScript version

- No Next.js UI, no LangGraph.js orchestration graph — a plain sequential pipeline of PHP function/class calls (`search → fetch → summarize`) replaces the graph.
- Offline mode uses canned search results and local HTML fixtures instead of live Tavily/Firecrawl calls.

## Status

Scaffold only — no implementation yet. This README documents the intended
shape; see [`PYTHON-PHP-REPLICATION-PLAN.md`](../../../../PYTHON-PHP-REPLICATION-PLAN.md)
§6 for the full port specification.

## Run offline (pending implementation)

```bash
# from the repo root, once implemented:
php examples/ch01-landscape/enterprise-risk-auditor/src/main.php
```

No API keys required — the offline-deterministic fallback path runs by
default (see the root README's Conventions section).

## Run live (pending implementation)

```bash
cp examples/ch01-landscape/enterprise-risk-auditor/.env.example examples/ch01-landscape/enterprise-risk-auditor/.env
# fill in real keys, then:
php examples/ch01-landscape/enterprise-risk-auditor/src/main.php
```

## Test (pending implementation)

```bash
vendor/bin/phpunit --testsuite ch01
```

Live tests (tagged `@group live`) are excluded by default; run them
explicitly with `vendor/bin/phpunit --group live` once real keys are set in
a local `.env`.

## Environment variables

- `OPENAI_API_KEY` — Used for the risk-score/summary LLM call.
- `TAVILY_API_KEY` — Real-time web search for breach news and threat intel.
- `FIRECRAWL_API_KEY` — Scrapes vendor security/privacy pages to markdown.
