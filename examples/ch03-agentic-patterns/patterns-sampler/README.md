# patterns-sampler (Chapter 3 — Agentic Patterns)

PHP port of the TypeScript `ch03-agentic-patterns/patterns-sampler` sampler
(`agentic-ai-architectures/examples/ch03-agentic-patterns/patterns-sampler/`). Chapter 3 is a
theory chapter cataloguing the core agentic workflow patterns; this
sub-project makes that theory runnable: eight tiny, single-shot demos, each
one visible LLM call at a time, each with a printed step-by-step trace.

## Product design

See [`docs/PRODUCT.md`](./docs/PRODUCT.md) for the product view; diagrams in `docs/`.

![Screenshot](./docs/screenshot.png)

## Architecture

![Context](./docs/context.png)

![Components](./docs/components.png)

Eight patterns (§3.2–§3.4), each a plain PHP class over the same one-call
`Llm` seam — no framework. The LLM seam (`src/Llm.php` + `LlmRequest`/`LlmResponse`,
`OpenRouterLlm`, `MockLlm`, `FallbackLlm`, `LlmFactory`, plus `Clock`/`RealClock`/`FixedClock`/`Tracer`)
is a self-contained, vendored copy — same shape and philosophy as the rest of this
repo's cross-chapter vendoring convention (ch07's copy of the ch06 experience
buffer). It adds **zero new dependencies**: `OpenRouterLlm` reuses the root `openai-php/client`
package pointed at OpenRouter's OpenAI-compatible API, exactly like ch14. See
[`docs/runtime.png`](./docs/runtime.png) for a representative run (06 Evaluator-Optimizer)
through this seam.

## Module layout

```
src/
├── Llm.php                # the Llm seam interface
├── LlmRequest.php          # request value object
├── LlmResponse.php         # response value object
├── OpenRouterLlm.php       # real calls via openai-php/client, pointed at OpenRouter
├── MockLlm.php             # deterministic ordered script queue
├── FallbackLlm.php         # key set but a call fails -> one stderr line, then the script
├── LlmFactory.php          # env-driven selection (OPENROUTER_API_KEY -> live, else mock)
├── Models.php              # model tiers from OPENROUTER_MODEL* env, with OpenRouter defaults
├── Json.php                # JSON-in-text decode; returns a typed error string, never throws
├── Clock.php / RealClock.php / FixedClock.php  # injectable clock (no wall-clock in logic or tests)
├── TraceLine.php / Tracer.php                  # numbered aligned trace printer
└── Patterns/
    ├── Pattern.php         # the shared contract bin/main.php runs each demo through
    ├── FiveStepLoop.php
    ├── Reflection.php
    ├── ToolUse.php
    ├── PlanningDag.php
    ├── SupervisorTeam.php
    ├── EvaluatorOptimizer.php
    ├── DynamicRouting.php
    └── HandoffSwarm.php
bin/
└── main.php                # CLI entry: runs 01→08 in order, or one by number
tests/
├── LlmTest.php             # seam: MockLlm ordering, LlmFactory selection, JSON boundary
├── FallbackLlmTest.php     # a failed live call continues from the matching script entry
├── PatternsTest.php        # one load-bearing invariant per pattern
└── E2E/
    ├── CliTest.php         # bin/main.php keyless, and with a key whose calls fail: exit 0, offline output
    └── SmokeTest.php       # #[Group('live')] — one live call per pattern, excluded by default
```

## Prerequisites

- **PHP** with the repo root Composer dependencies installed (`openai-php/client`).
- An **OpenRouter** API key — https://openrouter.ai/keys — only needed to run/test live; offline is the default and needs nothing.

```bash
cp examples/ch03-agentic-patterns/patterns-sampler/.env.example \
   examples/ch03-agentic-patterns/patterns-sampler/.env
$EDITOR examples/ch03-agentic-patterns/patterns-sampler/.env   # set OPENROUTER_API_KEY (optional, live only)
```

## Quick start

No API key needed — every demo runs against a scripted, deterministic
`MockLlm`:

```bash
# from the repo root
php examples/ch03-agentic-patterns/patterns-sampler/bin/main.php        # all 8, in order
php examples/ch03-agentic-patterns/patterns-sampler/bin/main.php 06      # one demo (Evaluator-Optimizer)
```

To run live, copy `.env.example` to `.env` in this directory and set
`OPENROUTER_API_KEY`. Then run the same commands above; `bin/main.php` prints
`LIVE via OpenRouter` instead of `offline MockLlm`, and every call goes to
`~google/gemini-flash-latest` (override via `OPENROUTER_MODEL`/`OPENROUTER_MODEL_SMALL`/
`OPENROUTER_MODEL_FRONTIER`). If a live call fails (a bad key, no network), the demo
prints `live call failed (<exception class>); continuing offline` on stderr and
finishes from its script, so the run still exits 0. The defaults are OpenRouter's rolling aliases, which always point to the newest model of a family; the book prints `google/gemini-2.5-flash` and `google/gemini-2.5-pro`, which OpenRouter stopped serving in December 2026. Set the variable to pin a specific model.

## Run with a local model (Ollama)

You can run this example against a free model on your own machine, with no account and no cost. Ollama exposes an OpenAI-compatible endpoint, and `OPENROUTER_BASE_URL` points the client at it. The address must use https, or plain http to this machine only; any other address is refused, because the API key goes with every request.

```bash
ollama pull gemma3:4b
export OPENROUTER_BASE_URL=http://localhost:11434/v1
export OPENROUTER_API_KEY=ollama      # any non-empty value; Ollama ignores it
export OPENROUTER_MODEL=gemma3:4b OPENROUTER_MODEL_SMALL=gemma3:4b OPENROUTER_MODEL_FRONTIER=gemma3:4b
php examples/ch03-agentic-patterns/patterns-sampler/bin/main.php 02   # one demo
```

A small local model is slower and less reliable than a hosted one. With `gemma3:4b`, demos 02, 05, 06, 07 and 08 finished with an answer; in demo 01 the model never chose the clean action, in demo 03 it did not reply in the final-answer shape, and in demo 04 it returned a plan that failed the schema check, which ended the run with exit code 255. Each demo took between 22 seconds and 2.5 minutes. The measured runs are in [results/local-model-2026-12-19.md](../../../results/local-model-2026-12-19.md), and the failure patterns are in [docs/FAILURE-MODES.md](../../../docs/FAILURE-MODES.md#local-model). Live runs are never part of the test suite.

## Tests

```bash
# from the repo root
php vendor/bin/phpunit --testsuite ch03
```

Fully offline and deterministic (`MockLlm` + `FixedClock`, no wall-clock or
network dependence in any assertion). The one exception,
`tests/E2E/SmokeTest.php`, is tagged `#[Group('live')]` — excluded by
`phpunit.xml`'s default group exclusion — and skips cleanly unless both
`RUN_LIVE_TESTS=1` and `OPENROUTER_API_KEY` are set:

```bash
RUN_LIVE_TESTS=1 OPENROUTER_API_KEY=sk-or-... \
  php vendor/bin/phpunit --testsuite ch03 --group live
```

## What this hands-on demonstrates

| # | Pattern | Class | Scenario |
| - | ------- | ----- | -------- |
| 01 | Five-Step Loop (§3.2.1) | `src/Patterns/FiveStepLoop.php` | Robot vacuum in a 5-cell corridor: scan → think → act → learn, looped until clean. |
| 02 | Reflection (§3.3.1) | `src/Patterns/Reflection.php` | 2-sentence ORM blurb: generator + critic loop, cap 3 passes, best-of-N fallback. |
| 03 | Tool Use & ACI (§3.3.2) | `src/Patterns/ToolUse.php` | "Seconds in 3.5 weeks?" — two tools, a deliberately invalid first call, typed-error retry. |
| 04 | Planning / plan-as-DAG (§3.3.3) | `src/Patterns/PlanningDag.php` | Lisbon trip brief as a DAG; a storm observation forces exactly one replan. |
| 05 | Supervisor team (§3.3.4) | `src/Patterns/SupervisorTeam.php` | Researcher → writer → editor chain producing a 3-bullet MCP explainer. |
| 06 | Evaluator-Optimizer (§3.4.1) | `src/Patterns/EvaluatorOptimizer.php` | Tagline for programmers' sparkling water; separate model tiers, threshold 85, oscillation guard. |
| 07 | Dynamic Routing (§3.4.2) | `src/Patterns/DynamicRouting.php` | Three tasks of different difficulty routed to small/mid/frontier models; per-task cost table. |
| 08 | Handoff / Swarm (§3.4.3) | `src/Patterns/HandoffSwarm.php` | Sales → tech → billing conversation with shared state and a ping-pong guard. |

Use cases per pattern (from the chapter): incident-remediation bots and
warehouse pickers (01); code-gen refined against feedback, tone/QA polishing
(02); database lookups, API orchestration — the ACI boundary MCP standardises
in Ch 12 (03); ETL pipelines, research fan-out, CI/CD agents (04); content
teams, code-review chains — the debuggability argument for vertical-first
(05); ad copy, legal drafting, SQL optimisation loops (06); cost-tiered
chatbots, support deflection, bulk document processing (07); omni-domain
support desks and sales→onboarding→billing funnels — A2A (Ch 11) is the
cross-org version (08).

## What is deliberately absent

Same no-framework stance as the TypeScript original — these belong in larger projects:

- **A framework or orchestration library** — no LangGraph/Agents-SDK/NeuronAI equivalent; the chapter's whole point is that these patterns are plain control flow over one visible LLM call each.
- **Native tool-calling APIs** — structured output is JSON-in-text, validated by small hand-written functions per pattern instead of a schema library.
- **In-process concurrency for Planning DAG** — the ready-set runs sequentially; `curl_multi` is deliberately not introduced.
- **OTel instrumentation / budget guardrails** — ch14's `observable-agent` (TypeScript) is where the `Llm` seam idea grows spans and hard caps.

## Simplifications vs the TypeScript version

- **Sequential fan-out, not parallel (Planning DAG only).** The TS
  `04-planning-dag.ts` uses `Promise.all` to run the independent A/B/C
  branch of the DAG concurrently. PHP has no cheap in-process concurrency
  (no event loop by default), so this port runs the same ready-set
  **sequentially**; `curl_multi` is deliberately not introduced — it would
  add complexity the chapter isn't about. The scheduling *logic* (ready-set
  computation, dependency gating, the one-replan-on-storm rule) is
  byte-for-byte the same lesson as the TypeScript version; only wall-clock
  concurrency drops.
- **Manual validators instead of zod.** Structured output is JSON-in-text,
  validated by small hand-written functions per pattern (e.g.
  `FiveStepLoop::parseAction()`, `ToolUse::callTool()`) instead of a schema
  library — the same "typed error string fed back to the model on retry"
  behaviour, just without a validation dependency.
- **No framework.** Same as the TypeScript original: no LangGraph/Agents-SDK/
  NeuronAI equivalent — the chapter's whole point is that these patterns are
  plain control flow over one visible LLM call each; a framework would hide
  exactly what's being taught.
- **Offline mock demonstrates mechanics, not model quality.** `MockLlm`'s
  scripted responses exercise the pattern's control flow (loop termination,
  reflection scoring, tool retry, replanning, delegation, oscillation
  detection, routing, handoffs) deterministically; they are not a claim
  about how well a real model would perform these tasks.
- **Handoff/Swarm (08) was implemented from the TypeScript original's behavioural spec**
  (`agentic-ai-architectures/examples/ch03-agentic-patterns/patterns-sampler/`) (the TS
  `08-handoff-swarm.ts` landed concurrently) and diverges from it in three
  documented ways: 4 scripted user turns instead of 3 (the 4th deliberately
  triggers the ping-pong guard), the guard reads the per-turn final-agent
  history rather than TS's per-hop visited list, and each turn performs at
  most one handoff hop (TS allows up to 4). Same invariants: announced
  handoffs, shared state travels, sales → tech → billing, one blocked
  ping-pong.

## Cross-chapter ties

| Chapter | Connection |
| ------- | ---------- |
| Ch 4 §4.4 Loop Pattern | Five-Step Loop (01) is the canonical Plan-Act-Observe loop shown at its smallest. |
| Ch 7 §7.8 Validation Reasoning Loop | Tool Use & ACI's (03) typed-error retry is the same gating idea applied to a single tool call. |
| Ch 11 A2A | Handoff / Swarm (08) is the single-process analogue of the cross-org A2A protocol. |
| Ch 12 MCP | Tool Use & ACI (03) previews the tool-calling boundary MCP later standardises. |
| Ch 14 `observable-agent` (TypeScript) | Its Verifier Agent is the production form of Reflection (02) / Evaluator-Optimizer (06). |

## Prior art & further reading

Same survey as the TypeScript original's README (prior-art section):
Vercel AI SDK's workflow-patterns docs (the de-facto TS catalog
of Anthropic's five workflow patterns), `openai/openai-agents-js`
`examples/agent-patterns/` + `examples/handoffs/`, `@langchain/langgraph-supervisor`/`-swarm`,
AutoGen AgentChat's team taxonomy (conceptual reference), and OpenRouter's
`@openrouter/agent` SDK.

## License

MIT — see [LICENSE](../../../LICENSE).
