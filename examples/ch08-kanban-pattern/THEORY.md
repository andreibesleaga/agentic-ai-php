# Chapter 8 — The Kanban Pattern

*Short orientation for the PHP port. Summarised in this repository's own words.*

## The core idea

Give a multi-agent team a **board** instead of a call graph. Work is cards; cards move through
columns; a card's output can be quoted by a later card. The payoff is that the state of the whole
team is one inspectable object — and that a **Human-in-the-Loop gate** becomes just another column:
a card parks in `AWAITING_VALIDATION`, the workflow reports `BLOCKED`, and nothing moves until a
person releases it.

## How it applies to this chapter's example

`multi-agent-etl/` runs four specialists over four cards: Extraction Alpha reads the invoice,
Extraction Beta the pricing records, Transform Delta reconciles and normalises, QA Gamma audits —
and QA Gamma's card requires external validation, so the board blocks before the ERP load.

Where things live: `src/Board/` is the board itself (`TaskStatus`, `WorkflowStatus`, `Board`,
`TaskCard`, `TaskResultInterpolator`, `BoardPresenter`); `src/Workflow/` is the execution graph and
its nodes, with `Nodes/HumanValidationNode.php` holding the gate; `src/EtlPipeline.php` is the
run → block → approve → resume cycle; `src/Llm/ProviderFactory.php` picks the offline or live
provider.

This is the **largest three-way divergence in the repository**, because the framework choice differs
in every language. What does *not* differ: the five task statuses, the four workflow statuses, the
`{taskResult:taskN}` interpolation syntax and the ASCII board are **hand-written in all three** —
NeuronAI has no concept of a task status or a column, and its exporters draw the node graph, not the
board.

## The three ports side by side

| | TypeScript (original) | Python | PHP (this repo) |
| --- | --- | --- | --- |
| Orchestration | **KaibanJS** 0.23.1 (`Agent` / `Task` / `Team`) | **from-scratch kanban framework**, `src/kanban.py` (~270 lines) | **NeuronAI** `Workflow` (`neuron-core/neuron-ai`): nodes, typed events, `interrupt()` / resume |
| Board model | the framework's | hand-written `Team` + `Task` | hand-written `Board` value object carried inside `WorkflowState` |
| `TaskStatus` / `WorkflowStatus` | KaibanJS' | hand-written `StrEnum`s, same names | hand-written backed enums, same names |
| `{taskResult:taskN}` | KaibanJS syntax | hand-written `interpolate_task_results()` | hand-written `TaskResultInterpolator` |
| HITL trigger | `externalValidationRequired: true` on the task | same flag on the `Task` dataclass | same flag on `TaskDefinition`, honoured by `TaskCard::statusAfterWork()` |
| HITL mechanism | `onWorkflowStatusChange` listener + `validateTask(id)` | the same two calls, re-implemented | `interrupt()` throws `WorkflowInterrupt`; `ValidationGate` reads it, `init($request)->run()` resumes **inside the node** |
| Board visual | KaibanJS' web board | ASCII `render_board()` | ASCII `BoardPresenter` |
| Tools | `@kaibanjs/tools` `PdfSearch` + `Firecrawl` over HTTP | two local-fixture readers | two NeuronAI `Tool`s over `samples/invoice.txt` and `samples/historical_pricing.csv` |
| Offline mode | none — needs a key | deterministic fake | `FixtureProvider` (extends NeuronAI's `FakeAIProvider`); a live failure degrades to it via `FallbackProvider` |
| Approval timing | `setTimeout(…, 3000)` | inline | inline — same transitions, no wall clock, so the E2E test is deterministic |
| Empty payload | `process.exitCode = 1` | non-zero exit | `PipelineResult::exitCode()` — non-zero if the board is not `FINISHED` or the payload is blank |

Model ids, task titles, prompts and `expectedOutput` strings are transcribed verbatim from the
TypeScript (Alpha/Beta on `gpt-4o-mini`, Delta/Gamma on `gpt-4o`); only the two sentences that named
an HTTP data source changed, because the port reads local fixtures. In all three, the offline run
demonstrates **board mechanics, not extraction quality**.
