# Chapter 9 — The Distributed Actor Model (excluded from this replica)

Notes for Chapter 9 of *Agentic AI Architectures: Multi-Agent System Patterns
with TypeScript*.

## What the TypeScript original demonstrates

[`kaiban-distributed`](https://github.com/andreibesleaga/agentic-ai-architectures/tree/main/examples/ch09-distributed-actor-model/kaiban-distributed)
is the **Global Research Swarm**: an orchestrator fans out to N competing
searcher actors over Redis/BullMQ (or Kafka), a writer node fans the results
back in, a reviewer applies governance checks, an editor gates on a
Human-in-the-Loop decision, and a Kanban web viewer visualises the board live.
It's a genuinely distributed, horizontally-scalable actor-mesh system —
Docker Compose for local runs, Kubernetes manifests (with HPA on queue depth)
for scaled deployment.

## Why it isn't ported here

At **~299 files / ~28,800 LOC**, `kaiban-distributed` is an infrastructure-heavy
distributed platform (Redis, BullMQ, Kafka, socket.io, Express, OpenTelemetry,
a React board UI, Docker Compose, Kubernetes manifests) — not a
teaching-scale example. Porting it to PHP would mean re-implementing a
message-broker-backed actor runtime from scratch, which is out of scope for
a book-companion translation exercise (see
[`PYTHON-PHP-REPLICATION-PLAN.md`](../../../PYTHON-PHP-REPLICATION-PLAN.md)
§1 Executive Summary and §6 ch09 spec, which excludes this chapter in both
the Python and PHP replicas for the same reason).

The chapter's ideas — fan-out across competing worker actors, fan-in through
aggregator nodes, governance review, then a HITL gate — are still visible in
this PHP repo's smaller, single-process examples:

- Chapter 17's `AgenticMedicalImagingHelper` (once implemented) will use a
  manual `GraphOrchestrator` for a single-process fan-out/fan-in over a
  series of images — a small-scale stepping stone toward the actor-mesh
  topology this chapter describes.
- Chapter 8's `multi-agent-etl` shows task-level state-machine handoff
  (`BLOCKED` → HITL validation → resume) without a distributed broker.

## Where to go for the real thing

Read and run the original:
[`agentic-ai-architectures/examples/ch09-distributed-actor-model/`](https://github.com/andreibesleaga/agentic-ai-architectures/tree/main/examples/ch09-distributed-actor-model)

**Note:** the `kaiban-distributed` framework is licensed under GPL-3.0 —
review its own LICENSE file before any proprietary integration.

## License

MIT — see [LICENSE](../../LICENSE). (Applies to this stub only; the excluded
TypeScript project carries its own GPL-3.0 LICENSE.)
