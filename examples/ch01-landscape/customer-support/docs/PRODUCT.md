# Customer Support Resolution System (PHP) — Product Design

> Companion document for **Chapter 1** of *Agentic AI Architectures: Multi-Agent System Patterns
> with TypeScript*. This is the PHP replica; the TypeScript original's own `docs/` lives at
> `agentic-ai-architectures/examples/ch01-landscape/customer-support/docs/`.

## 1. Summary

A customer-support triage system built as the **supervisor pattern**: one classifier routes an
incoming message to one of three specialist workers, each worker answers from real order data, and
anything that moves money halts and waits for a named human decision. It is a CLI-first Laravel 13
application on the official `laravel/ai` SDK, and it is the one nested application in this
repository — about 2,600 lines under `app/`, of which roughly 1,500 are code and the rest is the
commentary a book example owes its reader, spread across four layers plus migrations and a seeder.

The chapter's point is topological, so the code is arranged to make the topology visible: the
classifier is a table, the dispatch is a `match`, and the human gate is a database row.

## 2. PRD — Product Requirements

- **Audience.** A PHP developer who has made single-turn LLM calls and wants the smallest honest
  multi-agent system — one that could plausibly be deployed, not one that only demos.
- **Problem.** A single agent with every tool attached degrades as tools accumulate: prompts get
  longer, the model's tool choice gets worse, and there is no place to put the rule "a refund needs
  a person". Splitting into specialists needs a router, and the router is the design.
- **Goals.** (a) route a message to exactly one of `billing` / `technical` / `triage`; (b) let each
  specialist answer from the real `orders` table through one tool; (c) hold every eligible refund
  for a human; (d) print the whole turn as an assertable transcript; (e) run the entire topology
  with no provider key, no `.env` and no network.
- **Non-goals.** Conversation memory across turns; a web or chat front end; MCP transport (Chapter
  12); authentication and audit of the approver (Chapter 15); vector retrieval and embeddings —
  `laravel/ai`'s embedding features want pgvector, and the repo-wide SQLite convention is preserved.
- **Acceptance criteria.** (a) `php artisan support:handle "…"` exits `0` with every provider key
  unset, on a fresh clone, with no manual migrate step; (b) a malformed `--client-id` exits `2` with
  one sentence and no stack trace; (c) an eligible refund creates exactly one `pending` approval row
  and the transcript's last line says so; (d) `support:approve <id>` twice exits `1` the second
  time; (e) a live routing call that throws produces the *same* domain, confidence and summary as
  the keyless run; (f) the full suite passes keyless.

## 3. SPEC — Functional & Non-Functional

**Functional**

- `HandleSupportMessage::__invoke(Ticket): Transcript` — route, dispatch, persist any approval,
  return the turn. This is the whole use case, and it is under thirty lines.
- `Router::route(Ticket): RoutingDecision` — the classifier port. `RoutingDecision` carries the
  domain, a confidence, a human-readable `summary` of *why*, and a `RoutingSource` of *who decided*.
- `Phraser::phrase(SupportDomain, string $facts): ?string` — the wording port. `null` means "use the
  template", and it is returned by the keyless implementation, by an empty model reply and by a
  failed call alike, so every caller has one shape to handle.
- `Worker::handle(Ticket): WorkerReply` — three implementations. A reply carries the agent name,
  the text, the tool calls made, the actions taken, and optionally an `Approval` to persist.
- Offline routing: most keyword votes wins; ties break toward the first domain in the table; no
  match goes to the generalist at confidence `0.30`. Matching keywords are reported in table order.
- Refund rule (verbatim from the TypeScript): a `delivered` order refunds in full; anything else
  refunds nothing, with the status named in the reason.
- Approval lifecycle: `pending → approved | rejected`, one-way. Deciding a decided approval throws
  `ApprovalAlreadyDecided`; deciding a missing one throws `ApprovalNotFound`. Both are typed domain
  exceptions under one `SupportException` base, and the command turns them into exit code `1`.

**Non-functional**

- `declare(strict_types=1)` everywhere; `final` by default; PHPStan **level 9** with Larastan, zero
  errors; Laravel Pint clean; constructor injection only.
- Keyless-green: `phpunit.xml` blanks every provider key with `force="true"`, so a stray network
  call is a test failure rather than an environment-dependent flake.
- Determinism: no `time()`, `now()` or `Carbon::now()` in logic or assertions. `ClockInterface` is
  injected and `FixedClock` is bound in the tests that assert timestamps.
- The domain layer has no framework, no I/O, no clock and no `env()`. `app/Domain/Support/` imports
  nothing from `Illuminate` or `Laravel\Ai`.
- Money is integer cents throughout; `formattedAmount()` is the only place it becomes a string.

**Out-of-scope**

- Concurrent handling of the same customer; queued/streamed provider calls; multi-currency.

## 4. User Stories

1. *As a customer*, I send one message and get an answer from the right specialist, with the orders
   it consulted shown, so I can tell it did not invent anything.
2. *As a customer requesting a refund*, I am told plainly that a person has to approve it, rather
   than being promised money by a model.
3. *As a support manager*, I list what is waiting, see the customer, order and amount, and approve
   or reject with one command.
4. *As a developer*, I clone the repository, run one command, and watch the whole topology work
   without a key, a `.env` or a network.
5. *As a developer*, I set one key and the same commands go live, with the same exit codes.
6. *As a reader of the book*, I can follow any single file top to bottom in one pass.

## 5. Architecture

```
Console/Commands ──► Application/Support ──► Domain/Support
   (artisan)            (use cases)            (entities, VOs, rules, PORTS)
        │                     │                          ▲
        └─────────────────────┴──── Infrastructure ──────┘
                                     (Eloquent, laravel/ai, clock)
```

Dependencies point inward. The domain declares four ports — `Router`, `Phraser`, `OrderRepository`,
`ApprovalRepository` — and infrastructure implements all four. `SupportServiceProvider` is the only
file that reads configuration and decides which implementation is bound; `RuntimeMode` is the only
object allowed to ask whether a key is set.

**Why DDD here (as in ch15 and ch17) and not in the other examples.** This is a genuine bounded
context: `Ticket`, `CustomerId`, `Order`, `Approval` and `RoutingDecision` are the language a
support organisation actually speaks, and `RefundPolicy` is a rule that outlives any of the code around it. Two of the
four ports are also real test seams. Chapter 6's ring buffer is an algorithm and gets no layers;
this does. The layering is three directories, not six — `SqliteStore` sits in infrastructure rather
than behind a `DatabaseProvisioner` interface, because there is exactly one implementation and no
seam to earn.

**Implementation map**

| Concern | File |
| ------- | ---- |
| Use case | `app/Application/Support/HandleSupportMessage.php`, `DecideApproval.php` |
| Offline classifier | `app/Domain/Support/KeywordRouter.php` |
| Live classifier | `app/Infrastructure/Ai/SupervisorRouter.php` |
| Sub-agents as tools | `app/Ai/Agents/Supervisor.php` (`tools()` returns three agents) |
| Specialist agents | `app/Ai/Agents/{Billing,Technical,Triage}Agent.php` (`CanActAsTool`) |
| Model-facing tool | `app/Ai/Tools/OrderLookupTool.php` |
| Money rule | `app/Domain/Support/RefundPolicy.php` |
| Human gate | `app/Domain/Support/Approval.php`, `app/Console/Commands/SupportApproveCommand.php` |
| Composition root | `app/Providers/SupportServiceProvider.php` |
| Seam switch | `app/Infrastructure/Ai/RuntimeMode.php` |
| Fixture data | `database/seeders/OrderSeeder.php` — the TypeScript's sixteen rows, verbatim |

## 6. Testing strategy

61 tests, all keyless. Unit tests cover the pure domain (`Ticket`, `CustomerId`, `KeywordRouter`
with a data provider over every rule, `RefundPolicy`, `Approval`) and the three workers against
in-memory repository fakes. Feature tests cover the tool against seeded SQLite, the approval flow
end to end, and both commands at the artisan boundary including exit codes.

The live arm is tested without a key using `laravel/ai`'s first-party doubles: `Supervisor::fake()`
with a scripted `ToolCall`, `->preventStrayPrompts()` to make an unscripted call an error,
`assertPrompted()` to check the customer's message reached the model, and `assertNeverPrompted()` to
prove the keyless path opens nothing. `SupervisorRoutingTest` also asserts arm three directly: a
faked provider that throws must produce the identical domain, confidence and summary as
`KeywordRouter` on its own.

`SupportCommandTest::the_whole_transcript_is_deterministic_offline()` asserts one full turn as a
literal ten-line array. That test is the reason `Transcript::lines()` returns data instead of
calling `$this->line()` directly, and it is the strongest single guarantee in the example.

## 7. Risks & mitigations

| Risk | Mitigation |
| ---- | ---------- |
| `laravel/ai` is pre-1.0 and renames things between patch releases | pinned to exact `0.11.3`; every class and method used was verified against the installed package, not against docs |
| A pre-1.0 SDK breaking would break the example | the SDK is only reachable through `Router` and `Phraser`; the keyless path constructs no `laravel/ai` object at all |
| A nested `vendor/` inflates CI | one dedicated CI job for this directory; the root suite is untouched |
| A model inventing an order or an amount | the model never sees a decision — `RefundPolicy` decides and `OrderLookupTool` reports; prompts forbid invention and the templates are the fallback |
| Timestamp-dependent tests | PSR-20 clock injected; `FixedClock` bound in every test that asserts a time |
