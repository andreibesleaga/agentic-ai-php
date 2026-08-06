# Multi-Agent ETL (PHP) — Product Design

> Companion document for **Chapter 8** of *Agentic AI Architectures: Multi-Agent System Patterns
> with TypeScript*. This is the PHP replica; the TypeScript original's own `docs/PRODUCT.md` lives at
> `agentic-ai-architectures/examples/ch08-kanban-pattern/multi-agent-etl/docs/PRODUCT.md`.

## 1. Summary

A four-agent ETL pipeline on a Kanban board with an explicit Human-in-the-Loop gate before the ERP
load. Extraction Alpha reads the invoice, Extraction Beta the historical pricing records, Transform
Delta reconciles and normalises them into JSON, QA Gamma audits the result — and QA Gamma's card
requires external validation, so the board blocks and waits for a person.

The TypeScript original runs on **KaibanJS**, which has no PHP equivalent. This port runs on
**NeuronAI**'s `Workflow` module: typed nodes and events for execution, and its native `interrupt()`
/ resume primitive for the human gate. NeuronAI has no notion of a task, a column or a card, so the
board itself — `TaskStatus`, `WorkflowStatus`, `Board`, `TaskCard`, `{taskResult:taskN}`
interpolation and the ASCII render — is hand-written and travels inside `WorkflowState`. About
2,400 lines of PHP across `src/`, of which `src/Board/` is the part the chapter is actually about.

## 2. PRD — Product Requirements

- **Audience.** A PHP developer building agentic data pipelines who needs *visible, governable*
  orchestration rather than a pile of chained calls — and who wants to see where a framework helps
  and where it does not.
- **Problem.** Multi-agent execution goes opaque fast. Which agent stalled? Which task is blocked?
  What is waiting on a human? Answering that needs one shared state machine and a board, not logs.
- **Goals.** (a) one board shared by every agent; (b) a HITL approval before the high-stakes side
  effect; (c) a task's output quotable by the next task through `{taskResult:taskN}`; (d) a
  reconciliation check that is real arithmetic rather than a canned string; (e) the whole thing
  runnable with no API key.
- **Non-goals.** A hardened production ETL connector; a PDF parser or an embedding model; persistent
  board state across processes; multi-team coordination; retry/backoff policies.
- **Acceptance criteria.** (a) the board blocks on QA Gamma's card, reporting `BLOCKED` with that
  card in `AWAITING_VALIDATION`; (b) approval resumes execution *inside* the interrupted node and
  moves the card `VALIDATED` → `DONE`; (c) an unapproved board stays `BLOCKED` and yields no
  payload; (d) the audited grand total equals the sum of the line items; (e) `bin/main.php` exits 0
  with every provider key unset, and non-zero if the board did not finish or the payload is blank.

## 3. SPEC — Functional & Non-Functional

**Functional**

- `EtlPipeline::run(): PipelineResult` — the entry point. It runs the workflow, catches
  `WorkflowInterrupt`, plays the human's part through `AutoApprover` + `ValidationGate`, resumes,
  and resolves the board.
- Board contract: five task statuses (`TODO`, `DOING`, `AWAITING_VALIDATION`, `VALIDATED`, `DONE`)
  and four workflow statuses (`RUNNING`, `BLOCKED`, `FINISHED`, `ERRORED`) — KaibanJS' vocabulary,
  kept verbatim because the TypeScript listing literally calls
  `getTasksByStatus('AWAITING_VALIDATION')` and tests `status === 'BLOCKED'`.
- Result passing: `TaskResultInterpolator` resolves `{taskResult:taskN}` against finished cards; an
  id with no result yet is left in place, so broken wiring shows up in the prompt instead of
  silently vanishing.
- Graph: `ExtractInvoiceNode → ExtractPricingNode → TransformNode → AuditNode →
  HumanValidationNode`, joined by the typed events in `src/Workflow/Events/`.
- Provider seam: `ProviderFactory` returns a `FixtureProvider` per task with no key, or NeuronAI's
  `OpenAI` provider wrapped in `FallbackProvider` with one. Model ids are the TypeScript's own —
  `gpt-4o-mini` for the two extractors, `gpt-4o` for the transformer and the auditor.
- Tools: `ReadInvoiceTool` and `ReadPricingTool` read `samples/invoice.txt` and
  `samples/historical_pricing.csv` from local disk.

**Non-functional**

- `declare(strict_types=1)` everywhere; PHPStan level 9; PHPMD complexity limits; PSR-12.
- No network at test time — the offline provider is the default and the live test is
  `#[Group('live')]`, excluded by default.
- Determinism: approval happens inline rather than on a timer (the TypeScript's
  `setTimeout(…, 3000)`), the workflow id is fixed rather than `uniqid()`-derived, and the E2E test
  asserts the rendered board. Nothing in the suite reads the wall clock.
- Immutability: `Board` and `TaskCard` are `final readonly`; every transition returns a new value.
  That is what lets NeuronAI serialise the whole board across an interrupt without surprises.
- Inheritance depth: the four task nodes delegate to `CardWorker` by composition rather than sharing
  a `TaskNode` base class, which would have put them three levels below `Node`.

**Out-of-scope**

- Real PDF/XLS parsing, network fetching, an ERP connector, or durable cross-process board state
  (swapping `InMemoryPersistence` for `FilePersistence` is the one-line change that starts it).

## 4. User Stories

1. *As an operator, I want a board so that I can see where the pipeline is.*
   `BoardPresenter` renders the five columns with every card in its current one, under a header
   carrying the team name and the workflow status — printed by `bin/main.php` at the end of every
   run.

2. *As an operator, I want a human gate before the ERP write so that automation never commits
   unverified data.*
   `HumanValidationNode::__invoke()` calls `interrupt()`. NeuronAI persists node + state + event and
   rethrows; the board is `BLOCKED` with QA Gamma's card in `AWAITING_VALIDATION` until
   `validateTask()` records an approval and `init($request)->run()` resumes inside that method.

3. *As an operator, I want a declined approval to be safe.*
   `WorkflowInterruptTest` proves an unapproved board stays `BLOCKED`, produces no payload, and
   exits non-zero.

4. *As a developer, I want one task to consume another's output without hand-wiring.*
   `CardWorker::prompt()` interpolates `{taskResult:task1}` / `{taskResult:task2}` from
   `Board::results()` before the agent is called.

5. *As a reader without an API key, I want the pipeline to run anyway.*
   `FixtureProvider` extends NeuronAI's `FakeAIProvider` and answers as a function of the prompt, so
   the reconciliation arithmetic is real. It also answers the first call with a `ToolCallMessage`,
   which makes the framework's real tool loop run — offline and live take the same code path.

6. *As a CI owner, I want an empty result to fail loudly.*
   `PipelineResult::exitCode()` returns 1 when the board is not `FINISHED` or the payload trims to
   nothing, matching the TypeScript's `process.exitCode = 1`.

## 5. Architecture

Context, runtime and component diagrams are shared with the TypeScript original — the pipeline shape
is unchanged by the port; only the orchestration label differs (PHP 8.3 + NeuronAI `Workflow` in
place of Node + KaibanJS). See
`agentic-ai-architectures/examples/ch08-kanban-pattern/multi-agent-etl/docs/` for `context.png`,
`runtime.png` and `components.png`.

The PHP-specific shape:

```
bin/main.php  (the edge: env, samples dir, stdout, wiring)
   │
   ├── ProviderFactory ──> AIProviderInterface ──┬── FallbackProvider ──> NeuronAI OpenAI
   │                                             └── FixtureProvider   (extends FakeAIProvider)
   ├── EtlTeam ──────────> the four Agents + their two Tools
   ├── EtlWorkflowFactory > EtlWorkflow (NeuronAI: nodes, events, interrupt, persistence)
   │        │
   │        └── Nodes ──> CardWorker ──> Board  (TODO -> DOING -> AWAITING_VALIDATION | DONE)
   │                          │
   │                          └── TaskResultInterpolator
   ├── EtlPipeline ──────> run -> WorkflowInterrupt -> ValidationGate -> AutoApprover -> resume
   └── BoardPresenter ───> the ASCII board
        │
        └── BoardState  (the single narrowing point between Board and WorkflowState)
```

## 6. Implementation Map

| Chapter primitive | Implementation |
|---|---|
| Kanban state machine | `Board/TaskStatus.php` + `Board/WorkflowStatus.php` (hand-written — NeuronAI has no task status) |
| The board and its cards | `Board/Board.php`, `Board/TaskCard.php`, `Board/TaskId.php` |
| Agent / Task / Team | `Agents/*.php`, `Tasks/EtlTasks.php` + `Tasks/TaskDefinition.php`, `EtlTeam.php` |
| Result passing (`{taskResult:taskN}`) | `Board/TaskResultInterpolator.php`, applied in `Workflow/CardWorker.php` |
| Human-in-the-Loop gate | `Workflow/Nodes/HumanValidationNode.php` (`interrupt()`), `Hitl/ValidationGate.php`, `Hitl/AutoApprover.php` |
| Board visualisation | `Board/BoardPresenter.php` |
| Tool integration | `Tools/ReadInvoiceTool.php`, `Tools/ReadPricingTool.php` |
| Execution graph | `Workflow/EtlWorkflow.php`, `Workflow/Nodes/`, `Workflow/Events/` |
| State bridge | `Workflow/BoardState.php` |
| Offline-fallback invariant (§7.1) | `Llm/ProviderFactory.php` + `Llm/FixtureProvider.php` + `Llm/FallbackProvider.php` |
| Fail-loud exit | `PipelineResult::exitCode()` |
| Sample assets | `samples/invoice.txt`, `samples/historical_pricing.csv` |

## 7. Summary

The interesting result of this port is the seam it exposes: a framework can own **execution and
interruption** without owning **the board**. NeuronAI gives the example a graph, typed edges,
persistence and a first-class `interrupt()` / resume primitive that maps onto the chapter's
`BLOCKED → validate → resume` cycle more directly than an event listener does. It gives nothing at
all for statuses, columns, cards or result interpolation — so those stay hand-written, which is
convenient, because they are precisely what Chapter 8 teaches.

That makes this the widest three-way divergence in the repository: TypeScript delegates the board to
KaibanJS, Python re-implements the whole kanban engine from scratch (`src/kanban.py`), and PHP
splits the difference. All three end up with the same five statuses, the same four workflow states,
the same interpolation syntax and the same ASCII board — which is the evidence that the pattern, not
the library, is the thing worth learning.

Offline, this demonstrates **board mechanics, not extraction quality**. The reconciliation is real
arithmetic over real fixture text; the "extraction" is a deterministic parse.

## 8. References

- Manuscript: Ch8 — architectural foundations, the Kanban state machine, the Human-in-the-Loop gate,
  and the hands-on listing this example ports.
- Code: `src/Board/`, `src/Workflow/`, `src/EtlPipeline.php`, `src/Llm/`, `bin/main.php`; tests under
  `tests/`.
- External: NeuronAI (`neuron-core/neuron-ai`) `Workflow`, `Interrupt` and `Testing` namespaces;
  OpenAI Chat Completions.
- Cross-chapter: Ch3 §3.3.4 (multi-agent collaboration), Ch9 (the same fan-out/HITL shape scaled
  across broker-backed actors — excluded from this replica), Ch10 (team archetypes),
  Ch15 (governance when board visibility is not enough).
