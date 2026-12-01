# Chapter 1 — The Agentic Landscape

*Short orientation for the PHP port. Summarised in this repository's own words.*

## The core idea

An "agentic system" is not one architecture, it is a **spectrum of topologies**, and the interesting
question is never *which model* but *how much autonomy the control flow gives away*. At one end sits
a fixed chain of model calls — easy to write, brittle to operate. At the other sits a graph that
decides its own next step and knows when to stop and ask a person. You should be able to name where
your system sits on that spectrum, because the failure modes differ at each point.

## How it applies to this chapter's examples

Three examples, deliberately one per shape, so the contrast is structural rather than described.
**`eco-pharma-redesigner/`** is a tightly-coupled sequential pipeline — `src/Pipeline.php` runs
vision → ESG → auditor, one hop after another. It is the chapter's *PoC Trap*: the easiest
multi-agent system to write and the hardest to run, because with no state, no retry and no
checkpoint, one failed hop loses the whole run. **`enterprise-risk-auditor/`** is a state graph with
a human gate — research → compliance → analysis → *halt* → a CISO decides → finalize or reject.
`src/RiskGraph.php` reimplements the parts of a graph framework that matter (typed shared state in
`VendorRiskState`, delta-only node returns, one reducer, a checkpoint at the interrupt) in about
sixty readable lines, and the gate genuinely halts. **`customer-support/`** is the supervisor
pattern: one classifier, a dispatch table of three specialists, and an approval row for anything that
spends money — the shape most production systems converge on, and the smallest one that is still
honestly multi-agent.

`customer-support/` is also the repo's **only nested Laravel application**, with its own
`composer.json` and `vendor/`. Both of its routers produce the same type:
`Domain/Support/KeywordRouter.php` votes substrings and scores `0.5 + 0.15 × matches` capped at
`0.95`, while `Infrastructure/Ai/SupervisorRouter.php` hands the three workers to a `laravel/ai`
agent as **tools** and reads the route off whichever sub-agent it delegated to, at a flat `0.90`.
Neither is trusted with the refund decision — `RefundPolicy` owns that in both modes. That is the
through-line across all three examples: **facts come from repositories, decisions come from code, and
only the wording comes from the model**, which is what lets each run keyless and deterministic and
still be the same system when a key is present.

## The three ports side by side

| | TypeScript (original) | Python | PHP (this repo) |
| --- | --- | --- | --- |
| Shape | pnpm + Turborepo monorepo, 6 packages, Next.js 15 front end | six-module CLI, ~480 lines | **nested Laravel 13 app — the only one in this repo** |
| Orchestration | LangGraph.js `StateGraph` + conditional edges | none — plain classes, by design | **official `laravel/ai` v0.11.3 agents** |
| Delegation | conditional edge on a Zod `DomainEnum` | `dict` of domain → worker | **sub-agents as tools** (`CanActAsTool` → `AgentTool`) |
| Routing domains | four: `hardware`, `billing`, `scheduling`, `faq` | three: `billing`, `technical`, `triage` | three — identical to Python (`SupportDomain` enum) |
| Data access | MCP server over `better-sqlite3`, 9 tools, stdio | frozen in-memory dict of the 16 rows | **SQLite + Eloquent behind domain repository interfaces** |
| User interface | CopilotKit chat widget, AG-UI events over SSE | CLI transcript | **two artisan commands**; transcript as `list<string>` |
| Human-in-the-loop | manager page + approval API route | `requires_human_approval` flag on the reply | **persisted `Approval` row + `support:approve`** |
| Offline mode | none — fails without a key | `OfflineLlm` | `KeywordRouter` + `NullPhraser`, plus `laravel/ai`'s own `Agent::fake()` |
| Layering | Clean Architecture across 6 packages | flat modules | **`Domain` / `Application` / `Infrastructure`** |
| Tests | 69 unit + 5 Docker E2E files | 103 offline + 2 live | 61, all keyless |

The Next.js / CopilotKit front end is **not ported in either replica** — both stop at a CLI
transcript, because the subject is the topology, not the chat surface. **Delegation** is where the
PHP port stops being a translation: in the other two the supervisor answers with a word that then has
to be validated, whereas here the workers are handed to the parent agent as tools, so the tool call
the provider reports *is* the routing decision — nothing to parse, nothing to drift. **Shape** is the
price paid for it, since Laravel cannot live in a flat `src/` directory. That asymmetry is
deliberate: a framework that makes one topology trivial is itself a data point about where that
topology sits on the spectrum.
