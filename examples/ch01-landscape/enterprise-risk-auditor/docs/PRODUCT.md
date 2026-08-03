# Enterprise Risk Auditor (PHP) — Product Design

> Companion document for **Chapter 1** of *Agentic AI Architectures: Multi-Agent System Patterns with TypeScript*.
> PHP replica of the TypeScript original's [`docs/PRODUCT.md`](https://github.com/andreibesleaga/agentic-ai-architectures/tree/main/examples/ch01-landscape/enterprise-risk-auditor/docs).

## 1. Summary

A **vendor-risk auditor** that runs four nodes — research, compliance, analysis, approval gate —
over a typed `VendorRiskState`, halts for a CISO decision, and only then finalises. The Chapter 1
canonical example of the **state-graph topology with a human approval gate**.

The TypeScript mounts it inside a single Next.js API route. This port runs it as a CLI
(`bin/main.php`): the same state machine, with the two HTTP routes collapsed into two calls, which
makes the halt visible in the terminal rather than hidden behind a second POST.

## 2. PRD — Product Requirements

- **Audience.** Risk and compliance teams onboarding new vendors; CISOs who need an audit trail
  before approving one.
- **Problem.** Vendor onboarding means assembling security-posture data, breach history, compliance
  gaps and a risk score — usually a multi-day human task. A linear script cannot model the
  conditional "halt for approval" step cleanly.
- **Goals.** (a) typed shared state across nodes; (b) external research from a page fetch and a web
  search; (c) an approval gate that *halts* the run until re-invocation; (d) finalisation only after
  an explicit decision; (e) the whole thing runnable with no API keys at all.
- **Non-goals.** Continuous monitoring (one-shot audit only); ML-derived risk scoring; multi-vendor
  batches; a web UI.
- **Acceptance criteria.** (a) `RiskGraph::invoke()` returns at `awaiting_approval` with
  `approved === null`; (b) every node sets `VendorRiskState::$status` to a `Status` case; (c)
  resuming runs only `finalize` or `reject`, never the earlier nodes; (d) the `messages` channel
  accumulates by concatenation, one message per node; (e) `bin/main.php` exits 0 with no keys set.

## 3. SPEC — Functional & Non-Functional

**Functional**

- `VendorRiskState`: `vendorUrl, vendorName, messages, securityData?, breachNews?, complianceGaps,
  riskScore, status, approved?`.
- One reducer, `VendorRiskState::withDelta()`: `messages` concatenates, every other field is
  last-write-wins (`$new ?? $previous`, matching the TypeScript channel functions exactly).
- Nodes: `research`, `compliance`, `analysis`, `approvalGate`, plus the `finalize` and `reject`
  terminals declared on `RiskGraph` (where the TypeScript declares them too).
- `Status`: `scanning | rag_check | analyzing | awaiting_approval | complete | rejected | error`.
- `RiskGraph::route()` returns `finalize`, `reject` or `__end__` from `$state->approved`.
- `Auditor::gatherIntelligence()` fetches `<vendorUrl>/security` then searches
  `security breaches or data leaks for <vendorUrl>`.
- `ComplianceCheck::run()` returns one gap string per unmet policy, in a fixed order.

**Non-functional**

- PHP 8.3+, `declare(strict_types=1)` everywhere, PHPStan level 9, PHPMD complexity limits.
- No API key is required to run or to test: three independent offline seams (fixtures for fetch,
  canned snippets for search, a template for the summary).
- Deterministic: no clock, no randomness, a constant thread id — two identical runs print identical
  bytes, and there is a test asserting it.
- A live call that throws degrades to its offline twin; a provider error never reaches the
  transcript.

**Out of scope**

- Cron-style continuous monitoring; multi-tenant vendor catalogues; GRC-tool integrations;
  persistence of checkpoints beyond the process.

## 4. User Stories

1. *As a security analyst, I want one command that produces a full vendor risk dossier so that I
   don't collate it from five sources by hand.*
   — Given a vendor URL, `bin/main.php` runs research → compliance → analysis, populating
   `securityData`, `breachNews`, `complianceGaps` and `riskScore`.

2. *As a CISO, I want the run to halt until I decide, so that no verdict is recorded without my
   sign-off.*
   — At `approvalGate` the run returns with `status = awaiting_approval` and `approved = null`.
   `updateState($thread, true|false)` then `invoke(null, $thread)` proceeds to `finalize` or
   `reject`, and re-runs nothing.

3. *As a developer, I want typed shared state so that nodes cannot silently desync on field names.*
   — A node returns a `StateFields` array; PHPStan checks the shape at every call site, and one
   reducer applies it.

4. *As a reader who just cloned the repo, I want it to run before I have any API keys.*
   — With no keys the fetch reads `fixtures/security_pages/`, the search reads
   `fixtures/search_results.json`, and the summary comes from `TemplateLlm`, whose scoring rule is
   printed in its own output.

## 5. Architecture

**Context.** One CLI process, three optional outbound integrations (Firecrawl, Tavily, OpenAI),
each with a local twin. No database, no server, no browser.

**Runtime — the state machine.**

```
                       ┌──────────────────────── VendorRiskState (typed, immutable) ───────────────────────┐
                       │                                                                                   │
 invoke(state, thread) ├─> research ──> compliance ──> analysis ──> approval_gate ──╢ INTERRUPT             │
                       │      │             │              │              │         ║ checkpoint[thread]   │
                       │   Auditor    ComplianceCheck   RiskLlm     (posts score)   ║ return to caller      │
                       └──────┼─────────────┼──────────────┼────────────────────────╨───────────────────────┘
                              │             │              │
             Scraper ◀────────┘             │              └────────▶ RiskLlm
             Searcher ◀───────┘             ▼                          ├─ OpenAiLlm   (key set)
               ├─ FirecrawlScraper / TavilySearcher (key set)          └─ TemplateLlm (no key, or on error)
               └─ FixtureScraper  / FixtureSearcher (no key, or on error)

 updateState(thread, approved)   ->  checkpoint gains `approved`
 invoke(null, thread)            ->  route() -> finalize | reject | __end__   (earlier nodes never re-run)
```

**Components.** `AuditCli` → `AuditFactory` → (`Nodes`, `RiskGraph`) → (`Auditor`,
`ComplianceCheck`, `RiskLlm`) → (`Scraper`, `Searcher`) implementations. Dependencies point one way;
nothing below `AuditFactory` reads the environment.

The TypeScript original's C4 diagrams (`context.png`, `runtime.png`, `components.png`) apply
unchanged except for the front end, and are not duplicated here.

## 6. Implementation Map

| Chapter primitive (§) | TypeScript | PHP |
|---|---|---|
| State-graph topology (Ch1 §1.6) | `lib/agent/graph.ts` `StateGraph` | `src/RiskGraph.php` |
| Typed shared state | `lib/types.ts` `VendorRiskState` | `src/VendorRiskState.php` |
| Concurrency-safe message channel | concat reducer on `messages` | `VendorRiskState::withDelta()` |
| Approval-gate routing | `routeApproval()` → `END` when undecided | `RiskGraph::route()` → `RiskGraph::END` |
| Halt and resume | `interruptAfter` + `MemorySaver` | `RiskGraph::INTERRUPT_AFTER` + the checkpoint array |
| Tool boundary (Ch3 §3.3.2 ACI) | `lib/services/*.ts` | `Scraper` / `Searcher` / `RiskLlm` |
| Single-process deployment | `app/api/agent/route.ts` | `bin/main.php` |

## 7. Cross-chapter ties

| Chapter | Connection |
|---|---|
| Ch 3 §3.3.2 | `Scraper`/`Searcher` are the tool boundary in its simplest form — two one-method interfaces. |
| Ch 3 | Replaces "first integer in the model's prose" with a structured-output boundary. |
| Ch 10 | Generalises halt-and-resume as the *Hierarchical with Pause Points* archetype. |
| Ch 14 | The telemetry and circuit breakers the two HTTP clients would grow at scale. |
| Ch 15 `compliance-proxy` | The network-layer analogue of this policy gate. |
| Ch 17 | Where a real graph framework earns its keep (fan-out/fan-in, not four sequential nodes). |

## 8. References

- Manuscript: Ch1 §1.6, `._File:` callouts for `lib/types.ts` and `lib/agent/graph.ts`.
- TypeScript code: `lib/types.ts`, `lib/agent/{graph,nodes}.ts`, `lib/services/{auditor,compliance}.ts`.
- External APIs: Firecrawl `POST /v1/scrape`, Tavily `POST /search`, OpenAI `chat/completions`.
- PHP dependencies: `guzzlehttp/guzzle`, `openai-php/client` (both already in the repo root).
