# Chapter 9 — The Distributed Actor Model

*Short orientation. This chapter is **excluded from both the Python and the PHP replicas** — see
[`README.md`](README.md), which this file agrees with.*

## The core idea

Once agents outgrow one process, direct calls stop working: a caller that must know where a worker
lives cannot survive that worker moving, crashing or being scaled out. The actor model answers with
**location transparency** — every hop goes through a broker rather than a reference. Fan work out
to N competing consumers, fan the results back in through an aggregator, review, then gate on a
human. Node crashes become re-queues instead of outages.

## Why there is no PHP example here

The TypeScript original, `kaiban-distributed`, is the **Global Research Swarm**: an orchestrator
fanning out to competing searcher actors over Redis/BullMQ (or Kafka), a writer fanning results
back in, a reviewer applying governance checks, an editor gating on a human decision, and a live
React Kanban board — plus Docker Compose, Kubernetes manifests with HPA on queue depth, socket.io
and OpenTelemetry. At roughly **299 files / 28,800 LOC** it is a distributed *platform*, not a
teaching-scale example, and porting it would mean re-implementing a broker-backed actor runtime
from scratch. Both replicas skip it for the same reason.

Note also that `kaiban-distributed` is licensed **GPL-3.0** in the TypeScript repository — review
its own LICENSE before any proprietary integration.

## The three ports side by side

| | TypeScript (original) | Python | PHP (this repo) |
| --- | --- | --- | --- |
| Example | `kaiban-distributed` | **not ported** | **not ported** |
| Orchestration | KaibanJS + BullMQ / Kafka | — | — |
| Transport | Redis, Kafka, socket.io, Express | — | — |
| Board UI | React + Zustand + Tailwind | — | — |
| Observability | OpenTelemetry (OTLP) | — | — |
| Deployment | Docker Compose, Kubernetes (HPA on queue depth) | — | — |
| Nearest local analogue | — | ch08 `multi-agent-etl` | ch08 `multi-agent-etl` (task-level `BLOCKED` → validate → resume, single process, no broker) |

Read and run the real thing at
[`agentic-ai-architectures/examples/ch09-distributed-actor-model/`](https://github.com/andreibesleaga/agentic-ai-architectures/tree/main/examples/ch09-distributed-actor-model).
