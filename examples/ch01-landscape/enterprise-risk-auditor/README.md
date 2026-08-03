# Enterprise Risk Auditor (PHP)

Chapter 1 — *The Agentic AI Landscape* · PHP replica of the TypeScript original at
[`ch01-landscape/enterprise-risk-auditor`](https://github.com/andreibesleaga/agentic-ai-architectures/tree/main/examples/ch01-landscape/enterprise-risk-auditor).

Stack: **Guzzle** (Tavily + Firecrawl over plain HTTP) + **openai-php/client** — both already in the
repo root `composer.json`. Zero new dependencies; no graph framework, no vendor SDKs.

## What it demonstrates

An autonomous vendor-risk audit that stops and waits for a human before anything is finalised:

```
vendor URL
  -> research      (Firecrawl fetches <vendor>/security ; Tavily searches for breaches)
  -> compliance    (four-policy internal baseline; string matching, extendable to policy RAG)
  -> analysis      (LLM scores the vendor 0-100 and justifies it)
  -> approval gate (HALT — state checkpointed, nothing written)
  -> CISO decides  -> finalize | reject   (earlier nodes are NOT re-run)
```

Three things are worth watching:

1. **Typed shared state.** One `VendorRiskState` travels the whole pipeline. Every node returns
   *only its delta*; a single reducer merges it (`messages` concatenates, everything else is
   last-write-wins). A node that returned the accumulated history instead would duplicate it
   quadratically — there is a test locking that down for every node, ported from the TypeScript
   suite.
2. **A gate that actually halts.** The run *returns* at `awaiting_approval` with the score posted
   and `approved === null`. Recording the decision and resuming continues from the checkpoint, so
   the fetch, the search and the LLM call never happen twice. That is the difference between a real
   human-in-the-loop and an `if` statement.
3. **Every external call has a fixture twin.** Search, fetch and summary each pick a live client or
   an offline one on their own key, independently — and a live call that throws degrades to the same
   fixture instead of killing the audit.

See [`docs/PRODUCT.md`](docs/PRODUCT.md) for the PRD / SPEC / user stories / architecture.

## Class layout

Mirrors the TypeScript `lib/` split, one concept at a time:

```
src/
├── VendorRiskState.php     # <- lib/types.ts + the StateGraph channel map (the ONE reducer)
├── Status.php Role.php Message.php
├── Nodes.php               # <- lib/agent/nodes.ts    one method per node, delta-only returns
├── RiskGraph.php           # <- lib/agent/graph.ts    node order, halt, checkpoint, resume, terminals
├── Auditor.php             # <- lib/services/auditor.ts   fetch /security, then search
│   ├── Scraper.php  FirecrawlScraper.php  FixtureScraper.php  HtmlToMarkdown.php
│   ├── Searcher.php TavilySearcher.php    FixtureSearcher.php
│   └── FirecrawlScrapeResponse.php  TavilySearchResponse.php  Intelligence.php
├── ComplianceCheck.php     # <- lib/services/compliance.ts  the four-policy baseline
├── RiskLlm.php OpenAiLlm.php TemplateLlm.php    # the LLM seam
├── AuditFactory.php        # the composition root: three independent key checks
└── AuditCli.php CliOptions.php UnknownThreadException.php
bin/main.php                # <- app/api/{agent,approve}/route.ts, collapsed into one CLI
fixtures/
├── search_results.json     # canned Tavily snippets, keyed by host
└── security_pages/
    ├── acme.com.html                  # fails all four policies, and has breach coverage
    └── northwind-secure.example.html  # clears the baseline
tests/{Unit,Integration,E2E}/
```

## Run offline

This is the default — no keys, no network, no cost:

```bash
php examples/ch01-landscape/enterprise-risk-auditor/bin/main.php
```

```
Auditing https://acme.com
  mode: offline (fixtures + template)

  [human] Begin vendor risk audit for: https://acme.com
  [ai] Collected security artifacts for acme.com.
  [ai] Identified 4 policy deviation(s).
  [ai] Risk Score: 93/100. 4 unmet baseline control(s): ...
  [ai] Audit complete. Risk Score: 93/100. Awaiting CISO approval to finalize report.

  status: awaiting_approval  |  risk score: 93/100
  compliance gaps: 4

CISO decision: APPROVE
  [ai] CISO approved. Final vendor risk report generated.

Final status: complete  |  risk score: 93/100
```

Options:

```bash
# the contrast case: a vendor that clears the whole baseline (score 20, zero gaps)
php examples/ch01-landscape/enterprise-risk-auditor/bin/main.php --vendor-url https://northwind-secure.example

# take the other branch out of the gate
php examples/ch01-landscape/enterprise-risk-auditor/bin/main.php --decision reject

# dump the final VendorRiskState as JSON
php examples/ch01-landscape/enterprise-risk-auditor/bin/main.php --json
```

Any vendor without a checked-in fixture gets `No security docs found.` — the same string the
TypeScript version falls back to when Firecrawl returns nothing — and therefore all four gaps.

## Run live (env vars)

```bash
cp examples/ch01-landscape/enterprise-risk-auditor/.env.example \
   examples/ch01-landscape/enterprise-risk-auditor/.env
$EDITOR examples/ch01-landscape/enterprise-risk-auditor/.env
php examples/ch01-landscape/enterprise-risk-auditor/bin/main.php --vendor-url https://your-vendor.example
```

| Variable | Stage | Offline default |
| -------- | ----- | --------------- |
| `OPENAI_API_KEY` | analysis — `chat/completions` risk summary | `TemplateLlm` (base 20 + 12/gap + 25 if breach coverage) |
| `TAVILY_API_KEY` | research — `POST https://api.tavily.com/search` | `fixtures/search_results.json` |
| `FIRECRAWL_API_KEY` | research — `POST https://api.firecrawl.dev/v1/scrape` | `fixtures/security_pages/<host>.html`, rendered locally |
| `OPENAI_MODEL` | optional model override | `gpt-4o` (the TypeScript original's model) |

The three keys are independent: set only one and only that stage goes live.

## Test

```bash
# offline, deterministic, no key needed (this is what CI runs)
php vendor/bin/phpunit --testsuite ch01

# live smoke tests (one real call per stage; each skips unless its own key is set)
OPENAI_API_KEY=... TAVILY_API_KEY=... FIRECRAWL_API_KEY=... php vendor/bin/phpunit --group live
```

142 offline tests for this example. All four TypeScript suites are ported case for case —
`compliance.test.ts` → `Unit/ComplianceCheckTest`, `auditor.test.ts` → `Integration/AuditorTest`,
`nodes.test.ts` → `Unit/NodesTest`, `graph.test.ts` → `Unit/RiskGraphTest` — plus the reducer, the
LLM seam, the HTML renderer, the two Guzzle-backed clients, the composition root, the end-to-end
audit and `bin/main.php` in a child process. All three external stages run for real (against
fixtures and templates) in the keyless suite; none of them is stubbed away.

## Simplifications vs the TypeScript version

- **The Next.js app is not ported** (repo-wide rule: no front ends). `app/page.tsx`, the Tailwind
  setup, `Dockerfile` and `railway.toml` are gone. The two API routes — `POST /api/agent` to start
  the audit and `POST /api/approve` to resume it — become two calls inside `AuditCli::audit()`,
  which makes the halting gate easier to see, not harder.
- **No graph framework.** `lib/agent/graph.ts` builds a LangGraph.js `StateGraph` with declared
  channels, `interruptAfter: ['approval_gate']` and a `MemorySaver`. `RiskGraph` reimplements
  exactly those observable properties in about sixty lines: an ordered node map, one
  `VendorRiskState::withDelta()` reducer, an interrupt point, a checkpoint array, and
  `updateState()` + `invoke(null)` to resume. There is no LangGraph for PHP, and at four sequential
  nodes a framework would hide the lesson. (§6 of the port plan specifies a sequential CLI pipeline
  here.)
- **No Tavily/Firecrawl SDKs.** Both APIs are called directly with Guzzle — `POST /search` with
  `{"query", "search_depth": "advanced"}` and `POST /v1/scrape` with `{"url", "formats":
  ["markdown"]}`, bearer auth on both. Same endpoints, same parameters, one fewer dependency, and
  the tests drive the real request-building code through a Guzzle `MockHandler` and assert the
  endpoint, headers and body.
- **`json_decode()` never reaches the pipeline.** Each adapter narrows its reply into a typed
  readonly DTO (`FirecrawlScrapeResponse`, `TavilySearchResponse`) at the boundary, dropping
  anything of the wrong type. That is what makes PHPStan level 9 pass here, and it is the actual
  lesson rather than a lint workaround.
- **LangChain's `BaseMessage` becomes a two-field `Message`.** `role` defaults to `Role::Ai`, so a
  node writes `new Message($text)` where the TypeScript writes `new AIMessage(text)`.
- **Collaborators are injected, not imported-and-mocked.** The TypeScript tests use
  `vi.mock('../lib/services/...')` and `vi.mock('../lib/agent/nodes')`; here `Nodes` takes its three
  collaborators as constructor arguments and `RiskGraph` takes its node map, so tests pass stubs and
  nothing is patched.
- **The checkpointer is an injected property, not a module singleton.** The TypeScript keeps one
  process-wide `MemorySaver` so both API routes see the same threads; this repo bans static mutable
  state, and one `RiskGraph` instance serving both calls has the same effect.
- **`getFirecrawl()`/`getSearch()` become `AuditFactory`.** The lazy TS singletons existed because
  the SDKs throw on a missing key; the factory makes that decision explicit and takes the
  environment as a constructor argument, so no test ever calls `putenv()`.
- **Offline fallbacks added** (the TypeScript original needs all three keys to run at all): local
  HTML fixtures for the fetch stage with a small dependency-free HTML→markdown renderer standing in
  for Firecrawl's, canned search snippets for the search stage, and a template risk summary. The
  template's score comes from a rule printed in its own output — `base 20 + 12/gap + 25 if breach
  coverage` — a deliberately transparent demo stand-in, and **not** a risk model.
- **Thread ids are fixed, not UUIDs.** The TS route calls `randomUUID()` per request; the CLI uses
  the constant `"cli-audit"` so runs are byte-reproducible (the repo's determinism rule) — there is
  a test asserting two runs print identical bytes.
- **Statuses** keep the TypeScript enum from `lib/types.ts` (`rag_check`, `awaiting_approval`, …).
  The original's `docs/PRODUCT.md` lists a slightly different set; the code is the source of truth,
  and the code was ported.
- **Fixture vendors are fictional** (`acme.com`, `northwind-secure.example`). The TS README suggests
  typing `https://stripe.com` into the UI; shipping a canned "risk score" for a real, named company
  would be irresponsible in a book example, so the offline vendors are invented. The live smoke test
  may hit a real public trust page, but asserts shape only — never a verdict.
- **No DDD layering.** This is a four-step pipeline, not a bounded context. `src/` stays flat, as
  the TypeScript's `lib/` does; Ch15 and Ch17 are where `Domain/Application/Infrastructure` earns
  its keep.
- **Architecture diagrams** are not duplicated here; `docs/PRODUCT.md` links to the TypeScript
  original's `docs/`.

## Production notes

Everything here is the simple version on purpose. At scale:

- **Checkpoints** would move out of the process — Redis or Postgres keyed by thread id, with a TTL
  and an audit log — so an approval can arrive hours later, from a different worker, and so a crash
  between the gate and the decision loses nothing.
- **Research would fan out.** The fetch and the search are independent and run sequentially here
  because Chapter 1's point is the naive pipeline. Guzzle's async pool would halve the wall-clock
  time; Chapter 10 generalises the shape.
- **The HTML renderer would go.** `HtmlToMarkdown` is sized for the checked-in fixtures. Real vendor
  pages need a parser (`ext-dom` + `DOMXPath`, or a library such as `league/html-to-markdown`),
  which is exactly what the live Firecrawl path buys you.
- **The compliance check would become retrieval.** String matching is deterministic and readable but
  brittle; the real version embeds the vendor's docs and queries a policy vector store, returning
  the same `list<string>` of gaps so nothing downstream changes.
- **The score would not come from a regex over prose.** Chapter 3's structured-output boundary
  (JSON mode plus a validator) replaces "first integer in the answer" — and the `50` default that
  exists here only because the TypeScript has it.
- **Rate limits, retries and budget** belong on the two HTTP clients: exponential backoff on 429,
  a circuit breaker per provider, and a per-audit token ceiling. Chapter 14 covers the telemetry
  that makes those decisions visible.

## License

MIT — see [LICENSE](../../../LICENSE).
