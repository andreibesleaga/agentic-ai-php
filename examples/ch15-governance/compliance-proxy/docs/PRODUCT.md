# Compliance Proxy (PHP) — Product Design

> Companion document for **Chapter 15** of *Agentic AI Architectures: Multi-Agent System Patterns
> with TypeScript*. This is the PHP replica; the TypeScript original's own `docs/PRODUCT.md` lives at
> `agentic-ai-architectures/examples/ch15-governance/compliance-proxy/docs/PRODUCT.md`.

## 1. Summary

A governance sidecar that speaks the OpenAI chat-completions protocol. An agent points its base URL
at the proxy and its code does not change — but every request now passes identity, rate, breaker,
firewall and policy gates before a byte reaches the provider, and every decision appends a
hash-chained audit record. The provider key lives only here; agents authenticate with their own
short-lived tokens.

About 3,800 lines of PHP (about 2,300 without comments and blank lines) across `Domain/` (pure
rules and ports), `Application/` (the guard chain) and `Infrastructure/` (Slim, JWT, YAML, PSR-18,
the audit file).

## 2. PRD — Product Requirements

- **Audience.** A platform engineer who has several agents in production, an AI Act or SOC 2
  obligation, and no appetite for asking every agent's author to re-implement the same controls.
- **Problem.** Governance implemented inside an agent is governance the next agent forgets. Auditors
  ask "which requests did you refuse, and can you prove it?" and per-agent logging cannot answer.
- **Goals.** (a) One enforcement point every agent must traverse; (b) rules in a reviewable file
  rather than in code; (c) an append-only, tamper-evident record of every decision; (d) protection
  against prompt injection and dangerous instructions *before* the provider is called; (e) the
  provider key isolated from agents; (f) the whole example runnable with no key at all.
- **Non-goals.** A model-based classifier; multi-tenant key management; distributed rate-limit or
  breaker state; log shipping and retention enforcement; TLS termination.
- **Acceptance criteria.** (a) An unsigned or forged token gets `401`, always with the same body;
  (b) a request whose model, token budget, tool or content the policy forbids gets `403` with the
  reasons, and the upstream socket is never opened; (c) a record is written for *every* request,
  forwarded or blocked; (d) record *n*'s `previousHash` equals record *n−1*'s `entryHash`;
  (e) an upstream that answers with anything but JSON never has its body relayed; (f)
  `bin/main.php` exits 0 with every provider key unset.

## 3. SPEC — Functional & Non-Functional

**Functional**

- `POST /v1/chat/completions` — the only policed route. Guard order: body cap (1 MB) → JWT →
  rate budget → `RequestPipeline` (breaker → firewall → policy) → upstream relay.
- `GET /health` — liveness only. It deliberately does not probe the provider: a health check that
  fails when the provider blinks takes the proxy down for the one reason the breaker exists to
  survive.
- `RequestPipeline::process(JwtClaims, ChatCompletionRequest, string $rawBody): PipelineResult` —
  the whole decision, with no HTTP, filesystem or clock in sight.
- Policy file: `version`, `roles` (allowed models / max tokens / tools, `*` for any), `pii`,
  `content_safety`, `eu_ai_act`, `encryption`, `rate_limit`. Validated in full at startup; every
  mapping error is fatal and names its exact path (`roles.researcher.max_tokens`).
- Audit record, JSONL, one line per request, mode `0600`:
  `id, timestamp, agentId, action, [reason], model, [tokenCount], policyViolations, requestHash,
  previousHash, entryHash`. Absent optionals are **omitted**, not `null`. `entryHash` is SHA-256 over
  the record serialised with `entryHash` set to `""`.
- Status vocabulary: `200` relayed · `400` malformed body · `401` no/bad token · `403` blocked ·
  `413` oversized · `429` rate limited · `502` unusable upstream response · `503` breaker open.

**Non-functional**

- `declare(strict_types=1)` everywhere; PHPStan level 9; PHPMD complexity limits; PSR-12.
- Dependencies point inward. `Domain/` has no framework, no I/O, no clock and no `$_ENV`;
  `getenv()` appears only in `Infrastructure/Config/Environment.php`.
- Determinism: the breaker and the rate limiter take a `Clock` port; the audit logger takes a PSR-20
  `ClockInterface`. No test sleeps, polls or reads the wall clock. The one deliberately random value
  is the record's UUID, which never appears in an assertion.
- No network at test time: the upstream is an injected PSR-18 stub, and the Slim app is driven with
  in-process PSR-7 requests. No socket, no port, no readiness polling.
- Cross-language compatibility: `policies.yml` and the audit record shape are byte-identical to the
  TypeScript original's, so a log written by any of the three implementations verifies under the
  other two. `Json` encodes with `JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE` for exactly that
  reason.

**Out-of-scope**

- Streaming responses; the embeddings and completions endpoints; response-side (output) filtering;
  policy hot-reload; multi-replica shared state.

## 4. User Stories

1. *As a platform engineer*, I set `allowed_models` for the `writer` role and know that no agent
   claiming that role can spend money on a larger model, whatever its code says.
2. *As a compliance officer*, I open `audit.jsonl`, recompute each `entryHash`, and can state that
   no record has been edited or removed since it was written.
3. *As a security engineer*, I read `content_safety` in `policies.yml` — plain regexes with names —
   and can sign off on what the firewall catches without reading PHP.
4. *As an agent developer*, I change one base URL and one API key. My prompts, my SDK and my
   response handling are untouched.
5. *As an on-call engineer*, a provider outage trips the breaker after ten failures in a minute and
   my agents get an immediate `503` instead of a queue of timeouts — and the breaker closes itself as
   the failures age out of the window, with no timer to reason about.
6. *As an auditor*, I can point at the `X-AI-Generated` and `X-AI-Model` headers on every relayed
   answer and see the AI Act transparency obligation being met at the network layer.

## 5. Architecture

```
                    ┌──────────────── Infrastructure/Http ────────────────┐
  agent ──JWT──▶    │ SecurityHeadersMiddleware → CompletionsController   │
                    │   body cap · JwtAuthenticator · SlidingWindowRate…  │
                    └───────────────────────┬─────────────────────────────┘
                                            ▼
                    ┌──────────── Application/RequestPipeline ────────────┐
                    │  decide():  breaker → firewall → policy engine      │
                    │  record():  always, on every branch                 │
                    └───────┬───────────────────────────────┬─────────────┘
                            ▼                               ▼
              Domain ports: CircuitBreaker,        FileAuditLogger
              SemanticFirewall, PolicyEngine,      (SHA-256 chain, 0600)
              AuditLogger, Clock
                            ▲                               ▲
              SlidingWindowBreaker · HeuristicFirewall · YamlPolicyEngine
                            │
                    ┌───────┴─── Infrastructure/Http/ProxyHandler ────────┐
                    │  PSR-18 client → provider   (the only socket)       │
                    │  body judged *before* the breaker is told           │
                    └─────────────────────────────────────────────────────┘
```

`ProxyBuilder` is the composition root and the one place the graph is assembled. The single shared
object worth noticing is the **circuit breaker instance**: the pipeline (which refuses requests while
it is open) and the proxy handler (which reports the failures that open it) must be looking at one
window. Two instances would produce a breaker that trips and a gate that never notices.

The C4 diagrams in `docs/context.png`, `docs/components.png` and `docs/runtime.png` are unchanged
from the TypeScript original — the architecture is the same; only the frameworks differ.

## 6. Implementation map

| Requirement | Implementation | Tests |
| ----------- | -------------- | ----- |
| Ordered guard chain | `Application/RequestPipeline.php` | `tests/Unit/RequestPipelineTest.php` |
| Policy as code | `Infrastructure/Policy/YamlPolicyEngine.php`, `PolicyMapper`, `policies.yml` | `YamlPolicyEngineTest`, `PolicyFileLoaderTest` |
| Ephemeral identity | `Infrastructure/Http/JwtAuthenticator.php` | `JwtAuthenticatorTest`, `Integration/ServerTest` |
| Rate budget per agent | `Infrastructure/Http/SlidingWindowRateLimiter.php` | `SlidingWindowRateLimiterTest`, `Integration/ServerTest` |
| Circuit breaker | `Infrastructure/SlidingWindowBreaker.php` | `SlidingWindowBreakerTest`, `Integration/ProxyHandlerTest` |
| Semantic firewall | `Infrastructure/HeuristicFirewall.php`, `InjectionPatterns.php`, `CompiledPattern.php` | `HeuristicFirewallTest`, `CompiledPatternTest`, `Integration/ServerBlockingTest` |
| PII detection | `Infrastructure/PiiDetector.php` | `PiiDetectorTest`, `YamlPolicyEngineTest` |
| Tamper-evident audit | `Infrastructure/FileAuditLogger.php`, `Domain/AuditRecord.php`, `Domain/HashChain.php` | `FileAuditLoggerTest`, `AuditRecordTest`, `Integration/ServerForwardingTest` |
| Upstream relay & sanitisation | `Infrastructure/Http/ProxyHandler.php`, `UpstreamBodyReader.php`, `UpstreamErrorBody.php` | `Integration/ProxyHandlerTest`, `UpstreamBodyReaderTest` |
| Encryption posture | `Infrastructure/EncryptionPolicyValidator.php` | `EncryptionPolicyValidatorTest` |
| Config validation | `Infrastructure/Config/ConfigLoader.php` | `ConfigLoaderTest`, `UpstreamConfigTest` |
| Decode boundaries | `Infrastructure/ArrayReader.php`, `Json.php`, `Http/ChatRequestMapper.php` | `ArrayReaderTest` |

## 7. Risks and their mitigations

| Risk | Mitigation here | What production adds |
| ---- | --------------- | -------------------- |
| The firewall misses a novel phrasing | Named, reviewable patterns; the audit log records what got through | A classifier alongside the heuristics; pattern review in the policy PR |
| A single file cannot hold a chain under concurrency | `LOCK_EX` append, safe on one host | A single writer: append-only stream, or a sequenced table |
| In-process rate/breaker state | Correct for one replica, and explicit about it | Shared state in Redis |
| A shared HMAC secret | `HS256` pinned, never read from the token header | `RS256`/`EdDSA` + JWKS + `aud`/`iss` checks |
| The proxy becomes an information-disclosure channel | Non-JSON upstream bodies are never relayed; error responses never carry an internal message | Same, plus egress review of the transparency headers |
| A policy typo silently disables a control | Every enum value validated by name; every mapping error fatal at startup | Policy files in review, with a schema check in CI |
