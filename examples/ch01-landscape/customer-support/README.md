# customer-support

Chapter 1 — The Agentic Landscape. PHP replica of
[`ch01-landscape/customer-support`](https://github.com/andreibesleaga/agentic-ai-architectures/tree/main/examples/ch01-landscape/customer-support)
in the [TypeScript original](https://github.com/andreibesleaga/agentic-ai-architectures).

Stack: **PHP 8.3 + Laravel 13** on the **official [`laravel/ai`](https://packagist.org/packages/laravel/ai)**
SDK, pinned at `v0.11.3`. CLI-first — no Vite, no JS, no CSS, no HTTP routes.

> **This is the one nested application in the repository.** It has its own `composer.json`, its own
> `vendor/`, its own `artisan` and its own `.gitignore`; it is excluded from the root classmap, the
> root `phpunit.xml`, the root `phpstan.neon` and the root `rector.php`, and it carries its own
> `phpstan.neon` (Larastan, level 9) and `phpunit.xml` instead. Run every command in this directory,
> never at the repo root. CI gives it a dedicated job. See
> [Why a nested app](#why-a-nested-app) for the reasoning.

## What it demonstrates

The **supervisor pattern**, which is the chapter's opening claim in miniature: a multi-agent system
is not a framework, it is *a classifier plus a dispatch table plus a rule about when a human must
decide*. One customer message goes in; a triage supervisor routes it to one of three specialists;
the specialist answers from real data; and anything that spends money stops and waits for a person.

```
message ──► Supervisor ──► routes to one of ──► Billing    ──► lookup_order tool ──► Approval row
                                                Technical  ──► lookup_order tool ──► resolved
                                                Triage     ──► coverage table    ──► resolved
```

| Pattern | Where it lives |
| ------- | -------------- |
| **Supervisor / router** | `app/Domain/Support/KeywordRouter.php` (offline) and `app/Infrastructure/Ai/SupervisorRouter.php` (live) |
| **Sub-agents as tools** | `app/Ai/Agents/Supervisor.php` — `tools()` returns three *agents*, `laravel/ai`'s flagship feature |
| **Tool-calling** | `app/Ai/Tools/OrderLookupTool.php` — one tool, schema declared to the model |
| **Human-in-the-loop** | `app/Domain/Support/Approval.php` + `support:approve` — hand-rolled, and deliberately so |
| **The LLM seam** | `app/Domain/Support/{Router,Phraser}.php` — two interfaces, keyless by default |

See [`docs/PRODUCT.md`](./docs/PRODUCT.md) for the PRD / SPEC / user stories / architecture.

## Module layout

```
app/
├── Domain/Support/          # no framework, no I/O, no clock, no env()
│   ├── Ticket.php           #   entity: one customer message
│   ├── CustomerId.php       #   value object: CLT-000, unrepresentable if invalid
│   ├── Order.php            #   entity, and OrderStatus / RefundEligibility beside it
│   ├── Approval.php         #   entity: the human-in-the-loop record + ApprovalState
│   ├── RoutingDecision.php  #   value object: where, how confident, and who decided
│   ├── KeywordRouter.php    #   the offline classifier — a table, not an if-ladder
│   ├── RefundPolicy.php     #   the money rule, as a pure domain service
│   ├── Router.php           #   ports: the two interfaces the outside world implements
│   ├── Phraser.php          #   …
│   └── OrderRepository.php  #   …and the two repository interfaces
├── Application/Support/     # use cases: orchestration, no SQL, no HTTP
│   ├── HandleSupportMessage.php   # route → worker → persist approval → transcript
│   ├── DecideApproval.php         # the manager's decision
│   ├── {Billing,Technical,Triage}Worker.php
│   └── Transcript.php             # one turn as data, which is the test's assertion surface
├── Infrastructure/          # everything that talks to something
│   ├── Ai/SupervisorRouter.php    # live routing via laravel/ai
│   ├── Ai/AgentPhraser.php        # live wording via laravel/ai
│   ├── Ai/NullPhraser.php         # keyless wording: returns null, always
│   ├── Ai/RuntimeMode.php         # the one object allowed to ask "is a key set?"
│   ├── Eloquent/*Repository.php   # the domain interfaces, in SQL
│   └── Eloquent/SqliteStore.php   # first-run migrate + seed, so the CLI just works
├── Ai/Agents/               # the laravel/ai agents: Supervisor + three specialists
├── Ai/Tools/OrderLookupTool.php
├── Console/Commands/        # support:handle and support:approve
├── Models/                  # Eloquent: Order, Approval — infrastructure detail only
└── Providers/SupportServiceProvider.php   # the composition root
```

## Sub-agents as tools — why this chapter got Laravel

The reason this port puts Laravel on Chapter 1 rather than on a protocol chapter is eight
lines long:

```php
final class Supervisor implements Agent, HasTools
{
    use Promptable;

    public function tools(): iterable
    {
        return [$this->billing, $this->technical, $this->triage];   // three *agents*
    }
}
```

Each worker implements `Laravel\Ai\Contracts\CanActAsTool`, so `laravel/ai` wraps it in an
`AgentTool` named after its routing domain. From the model's side, "hand this to Billing" is an
ordinary tool call. From ours, **the tool call the provider reports *is* the routing decision** —
there is no free-text answer to parse and no enum to re-validate, because `SupportDomain::tryFrom()`
on the tool name either matches or does not.

That is what `SupervisorRouter` reads. If the model delegated to nothing recognisable, or the call
threw, it falls through to the keyword table — the same answer the keyless run gives.

## The offline-fallback seam

Two interfaces, three arms each, and the composition root is the only file that knows which arm is
wired:

| | `Router` | `Phraser` |
| --- | --- | --- |
| **no key** | `KeywordRouter` — pure, no network | `NullPhraser` — returns `null`, always |
| **key, call ok** | `SupervisorRouter` — the delegated domain, confidence `0.90` | `AgentPhraser` — the specialist agent's prose |
| **key, call throws** | `KeywordRouter`'s answer, identically | `null`, so the template is used |

The division of labour inside each worker is what makes this work: **facts come from repositories,
decisions come from code, and only the wording comes from the model.** Whether a refund is granted
is `RefundPolicy`'s call in both modes; whether it needs a human is `WorkerReply`'s in both modes.
A live run and a keyless run therefore take the same decisions and record the same tool calls —
only the prose differs, which is exactly why an end-to-end transcript can be asserted keyless.

The broad `catch (Throwable)` in `SupervisorRouter` and `AgentPhraser` is deliberate, not sloppy: an
expired key, a dropped socket, a quota and a rate limit must all degrade to the deterministic answer
rather than crash the turn or leak a provider error string into a customer-facing transcript.

## Run offline

The default — no key, no `.env`, no network, no cost. The first run creates and seeds
`database/database.sqlite` itself:

```bash
composer install
php artisan support:handle "my invoice is wrong"
php artisan support:handle --client-id=CLT-003 "my airbook laptop screen is cracked"
echo "what does my warranty cover?" | php artisan support:handle
```

It prints `mode: offline (keyword router, templated replies)` and exits `0`.

### The human-in-the-loop

A refund never resolves inside the agent. It becomes a row, and the turn ends `pending manager
approval`:

```bash
php artisan support:approve          # list what is waiting
php artisan support:approve 1        # release it
php artisan support:approve 1 --reject
```

Approving something that does not exist, or deciding an already-decided approval, exits `1` with one
sentence and no stack trace. A malformed `--client-id` exits `2`.

## Run live

```bash
cp .env.example .env
$EDITOR .env            # set OPENROUTER_API_KEY (or OPENAI_API_KEY / ANTHROPIC_API_KEY)
php artisan support:handle "my invoice is wrong"
```

| Variable | Purpose | Offline default |
| -------- | ------- | --------------- |
| `OPENROUTER_API_KEY` | Presence of this is what flips the example live. | unset → keyword router |
| `OPENAI_API_KEY` / `ANTHROPIC_API_KEY` | Alternatives; pair with `AI_PROVIDER`. | unset |
| `AI_PROVIDER` | Which `config/ai.php` provider to use. | `openrouter` |
| `AI_MODEL` | Model id, or unset for the provider's default. | unset |
| `DB_DATABASE` | SQLite path. | `database/database.sqlite` |

The banner changes to `mode: live -> openrouter (…)`. Everything else about the run is the same,
including the exit codes.

## Test

```bash
php artisan test          # 61 tests, keyless, no network
```

61 tests: 34 unit (`Ticket`, `KeywordRouter`, `RefundPolicy`, `Approval`, the three workers) and 27
feature (routing, the order-lookup tool, the approval flow, and the two commands at the artisan
boundary). Every provider key is blanked in `phpunit.xml` with `force="true"`, so a test that
reaches for a socket fails loudly instead of depending on whoever's shell it runs in.

The live arm is covered without a key by `laravel/ai`'s own fakes — `Supervisor::fake([...])`,
`->preventStrayPrompts()`, `Supervisor::assertPrompted(...)`, `assertNeverPrompted()`. That is a
first-party offline double for a first-party SDK, which is the best possible answer to the repo's
keyless invariant: `SupervisorRoutingTest` asserts that the live path reads its route off a
`ToolCall`, that a failing provider lands on the keyword table's answer, and that the keyless path
never prompts a model at all.

Time is injected everywhere (`Psr\Clock\ClockInterface`, `Tests\Support\FixedClock`), so
`requested_at` and `decided_at` are asserted as literal strings.

## Why a nested app

Laravel is not a library you can drop into a flat `src/` directory — it wants `artisan`, `bootstrap/`,
`config/`, `database/migrations/` and a service container. Making the other seventeen examples in
this repository share that would impose a framework on examples that teach the opposite lesson. So
this one example is a real Laravel application in its own right, and pays for itself here because
Chapter 1's topology is exactly what `laravel/ai`'s sub-agents-as-tools feature was built for.

The cost is honest and contained: one extra `composer install`, one extra `vendor/`, and a dedicated
CI job that runs `composer install && php artisan test` in this directory.

Its quality gates are the nested equivalents of the repo's: `php artisan test`, PHPStan **level 9**
via Larastan (`phpstan.neon` here, not the root one), and Laravel Pint (PSR-12 preset, `pint.json`)
in place of the root `php-cs-fixer`; CI runs all three. The root PHPMD gate (`scripts/phpmd.sh`)
also scans this app; its six findings are suppressed in place with a reason:
`ExcessiveParameterList` on the constructors of `Order`, `Approval`, `RefundEligibility` and `WorkerReply` — those are entities and
value objects whose promoted `readonly` properties *are* their fields, and splitting an eight-column
row into nested DTOs to satisfy a parameter count is the ceremony this repository exists to avoid —
and `CouplingBetweenObjects` on `SupportServiceProvider`, which is the composition root and whose
job is to name everything it assembles.

## Simplifications vs the TypeScript version

- **The Next.js frontend is not ported, and neither is the monorepo.** The TypeScript original is a
  workspace of packages serving a CopilotKit chat widget: the browser streams AG-UI events out of
  `POST /api/chat`, and a manager approves refunds on a second page. Porting a React chat UI to PHP
  would teach nothing about agent architecture, so the whole frontend and the workspace layout are
  dropped — a repository-wide policy, not a decision taken here. The topology, the prompts, the
  routing rules, the refund policy and the seed data are all ported; the transport is a CLI.
- **The AG-UI event stream becomes a transcript.** `Transcript::lines()` returns the turn as a
  `list<string>` instead of streaming events to a browser. It is printed by the command and asserted
  wholesale by the end-to-end test — the same information, in the shape a CLI can actually use.
- **MCP is not used.** The TypeScript version reaches its database through a stdio MCP server named
  `customer-support-db`, exposing nine tools over `better-sqlite3` — `lookup_customer`,
  `lookup_warranty`, `lookup_order`, `check_refund_eligibility`, `create_claim`,
  `update_claim_status`, `get_available_slots`, `book_appointment`, `get_pending_approvals`. MCP is
  Chapter 12's subject; here the two operations the
  topology actually needs are a repository interface, and the model-facing surface is one
  `OrderLookupTool`. The tool's *output* still comes from `RefundPolicy`, so the model and the
  keyless run see the same truth.
- **Four routing domains fold into three.** The TypeScript `DomainEnum` is
  `hardware | billing | scheduling | faq`. `hardware` and `scheduling` are one conversation in
  practice — a cracked screen and the technician slot that fixes it — so they merge into
  **`technical`**, and `faq` becomes **`triage`**, which is also the generalist the TypeScript
  graph's default edge already pointed at. `SupportDomain` is the enum that keeps the three honest,
  and it is the same three the Python port uses.
- **The in-memory fixture becomes a table.** The TypeScript keeps sixteen orders in a module-level
  object. Here they are a migration plus `OrderSeeder` — same ids, SKUs, dates, statuses and amounts,
  verbatim — because the approval rows have to survive between two separate `artisan` invocations,
  which an in-memory fixture cannot do. `SqliteStore` migrates and seeds on first run so the reader
  still types one command, as they do in the TypeScript version.
- **Human-in-the-loop is hand-rolled, in both ports.** `laravel/ai` 0.10 does ship an approval
  primitive (`Contracts\Approvable`, `Approvals\Decisions`), but it pauses and resumes a provider run
  *inside one process*. A refund waiting overnight needs a row in a table, so this is an `Approval`
  entity and a second command — the same choice the TypeScript version made.
- **Offline mode added.** The TypeScript constructs its provider client at import time and simply
  fails without a key. This port runs the entire topology keyless, which is the repo-wide invariant.
- **`.env` is optional.** Every setting has a working default in `config/`, so a fresh clone runs
  with nothing to copy. `app/Bootstrap/LoadEnvironmentVariablesIfPresent.php` is the twelve lines
  that make a missing `.env` silence rather than a warning.

## Production notes

How this would change at scale — deliberately *not* built here, because it would cost the reader the
one-pass readability that is this example's point:

- **The keyword table is a fallback, not a classifier.** Substring voting is right for a
  deterministic offline path and wrong as a production router. At scale the offline arm becomes a
  small local classifier or an embedding nearest-neighbour over labelled tickets, and the confidence
  number becomes something calibrated rather than `0.5 + 0.15 × matches`.
- **Approvals need an actor and an audit trail.** `Approval` records *what* was decided and *when*,
  but not *who* — there is no auth in a CLI. Production wants the approver's identity, a reason
  field, an expiry (a refund pending for a month is a bug), and an append-only audit log; Chapter 15
  builds that side of it.
- **One turn, no memory.** Each `support:handle` is a fresh turn. Real support is a conversation, so
  production adds a `Conversation` aggregate — `laravel/ai` has `RemembersConversations` and a
  `ConversationStore` for exactly this — and the supervisor's routing becomes stateful.
- **The provider call is synchronous.** A live turn blocks the command for as long as the model
  takes. Production queues it (`->queue()` is already in `Promptable`) and streams or notifies.
- **Money is `int` cents, and should stay that way.** `amount_cents` is an integer column for the
  usual reason. What it does *not* carry is a currency — add one before this touches a second market.

## License

MIT — see [LICENSE](../../../LICENSE).

A real deployment must tell users they are talking to an AI system (EU AI Act Article 50(1)); this example does not.
