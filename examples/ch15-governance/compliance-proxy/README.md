# compliance-proxy

Chapter 15 — Security, Governance & Compliance. PHP replica of
[`ch15-governance/compliance-proxy`](https://github.com/andreibesleaga/agentic-ai-architectures/tree/main/examples/ch15-governance)
in the [TypeScript original](https://github.com/andreibesleaga/agentic-ai-architectures).

Stack: **PHP 8.3** + **Slim 4** / `slim/psr7` at the edge, `firebase/php-jwt` for identity,
`symfony/yaml` for policy, and an injected **PSR-18** client for the upstream call. The circuit
breaker, the PII detector and the semantic firewall are hand-written — they are the chapter's
lesson, and a library that hid them would delete it.

## What it demonstrates

Governance moved **off the agent and into the network path**. The proxy speaks the OpenAI
chat-completions protocol, so an agent points its base URL at it and nothing else changes — but now
every request passes one ordered guard chain before a single byte reaches the provider, and every
decision leaves a tamper-evident record.

```
POST /v1/chat/completions
  ├─ body cap (1 MB)                 an oversized prompt is a DoS vector before it is a policy question
  ├─ JWT identity                    who is calling — verified, never a header the caller set
  ├─ rate budget                     keyed on the verified `sub`, not the client IP
  ├─ circuit breaker  ┐
  ├─ semantic firewall ├─ the pipeline; each gate short-circuits
  ├─ policy engine    ┘
  └─ upstream         only if every gate passed
        ↳ append-only, SHA-256 hash-chained audit record — written on *every* path
```

| Pattern | Where it lives |
| ------- | -------------- |
| **Guard chain / ordered gates** | `src/Application/RequestPipeline.php` — breaker → firewall → policy → forward |
| **Policy as code** | `src/Infrastructure/Policy/YamlPolicyEngine.php` + `policies.yml` |
| **Ephemeral identity** | `src/Infrastructure/Http/JwtAuthenticator.php` — `HS256` pinned explicitly |
| **Sliding-window circuit breaker** | `src/Infrastructure/SlidingWindowBreaker.php` — injected clock, no timer |
| **Semantic firewall (OWASP LLM01)** | `src/Infrastructure/HeuristicFirewall.php` + `InjectionPatterns.php` |
| **PII detection (GDPR)** | `src/Infrastructure/PiiDetector.php` — patterns from the policy file, not from code |
| **Tamper-evident audit (EU AI Act Art. 12)** | `src/Infrastructure/FileAuditLogger.php` + `src/Domain/HashChain.php` |
| **Encryption posture attestation** | `src/Infrastructure/EncryptionPolicyValidator.php` |

The hash chain is unkeyed: it shows edits only if the latest hash is also stored somewhere else; it supports, but does not by itself meet, Article 12 record-keeping.

See [`docs/PRODUCT.md`](./docs/PRODUCT.md) for the PRD / SPEC / user stories / architecture, and
[`../THEORY.md`](../THEORY.md) for the chapter's idea and a three-language comparison.

## Module layout

```
src/
├── Domain/                  # pure: no framework, no I/O, no clock, no $_ENV
│   ├── Policy/              # the parsed policies.yml as value objects
│   ├── CircuitBreaker.php   # the four ports: breaker, firewall, policy engine, audit logger
│   ├── Clock.php            # the injectable monotonic clock
│   ├── AuditRecord.php      # the on-disk record shape — key order is a cross-language contract
│   └── HashChain.php        # requestHash / previousHash / entryHash
├── Application/
│   ├── RequestPipeline.php  # the guard chain: decide, then record — always both
│   └── PipelineDependencies.php
└── Infrastructure/
    ├── Clock/               # FixedClock (tests) | FrozenClock (audit) | MonotonicClock | SystemClock
    ├── Config/              # the environment as typed sections; nothing below reads getenv()
    ├── Http/                # Slim app, JWT, rate limiter, proxy handler, responses
    ├── Policy/              # YAML → Policy, and the engine that judges against it
    ├── SlidingWindowBreaker.php  HeuristicFirewall.php  PiiDetector.php  FileAuditLogger.php
    └── ProxyBuilder.php     # the composition root: read it top to bottom and you have the system
bin/main.php                 # keyless offline demo + `--serve`
public/index.php             # the listener entry point
scripts/generate-token.php   # mint an agent token for local testing
tests/
├── Unit/                    # pure logic: domain, pipeline, breaker, firewall, policy, audit
├── Integration/             # the Slim app via in-process PSR-7; the proxy handler via PSR-18
└── Support/                 # the four port fakes, the upstream stub, the harness
```

## Run offline

The default — no key, no network, no cost, no socket:

```bash
php examples/ch15-governance/compliance-proxy/bin/main.php
```

It builds the whole stack, prints the resolved config and the encryption-posture findings, then
pushes three representative requests through the guard chain — one allowed, one blocked for PII, one
blocked as prompt injection — and exits `0`. The demo audit log goes to the system temp directory,
never into the repo tree.

## Run live

```bash
cp examples/ch15-governance/compliance-proxy/.env.example examples/ch15-governance/compliance-proxy/.env
$EDITOR examples/ch15-governance/compliance-proxy/.env    # set UPSTREAM_API_KEY and JWT_SECRET
php examples/ch15-governance/compliance-proxy/bin/main.php --serve   # prints the listener command
php -S 127.0.0.1:8080 -t examples/ch15-governance/compliance-proxy/public \
    examples/ch15-governance/compliance-proxy/public/index.php
php examples/ch15-governance/compliance-proxy/scripts/generate-token.php
```

`scripts/generate-token.php` signs with a built-in development secret unless `JWT_SECRET` is set, so set it to the same value the proxy uses.

Then point any OpenAI-compatible client at `http://localhost:8080/v1` with the minted token as its
API key. The agent never sees the provider key — that is half the reason to run a proxy at all:
revoking one agent is a token change, not a key rotation across every caller.

## Test

```bash
php vendor/bin/phpunit --testsuite ch15      # 287 tests, keyless, no sockets, no sleeps
```

287 tests: 245 unit and 42 integration. The integration tier drives the **real Slim application**
with in-process PSR-7 requests — the PHP equivalent of Fastify's `app.inject()` and FastAPI's
`TestClient` — against a local PSR-18 stub upstream. Nothing binds a port, nothing polls for
readiness, nothing sleeps: both clocks are injected, so a sixty-second rate-limit window is
exercised by calling `advance()`.

The suite is a case-for-case port of the TypeScript original's and asserts the same numbers and the
same exact strings. `tests/Fixtures/policies.yml` is byte-identical to the TypeScript fixture, and
`policies.yml` is byte-identical to the TypeScript original's — verified by `diff`, and by a test
that loads both.

A fifth live tier sits outside that count, excluded by the `live` group and skipped when its
credentials are absent:

```bash
UPSTREAM_API_KEY=… JWT_SECRET=… php vendor/bin/phpunit --testsuite ch15 --group live
```

It builds the composition root's own stack — real config, real policy file, real Guzzle — and pushes
one 16-token completion through the whole chain to the provider, then asserts what matters more than
the answer: that the same prompt-injection and PII requests the offline tier blocks are **still
blocked with the real provider wired in**, and that not one byte of them left the process. A
recording tap on the PSR-18 client makes that an observation rather than an inference. The audit log
goes to a temp directory, never into this tree.

## Environment variables

| Variable | Purpose | Default |
| -------- | ------- | ------- |
| `UPSTREAM_API_KEY` | **Required.** Forwarded to the provider; agents never see it. | — |
| `JWT_SECRET` | **Required.** Verifies agent tokens (`HS256`). | — |
| `PORT` | Listen port. | `8080` |
| `UPSTREAM_URL` | Provider base URL; `/v1/chat/completions` is appended if absent. | `https://api.openai.com` |
| `POLICY_FILE` | The governance rules. | `./policies.yml` |
| `AUDIT_LOG_FILE` | The append-only JSONL log. | `./audit.jsonl` |
| `AGENT_TLS_TERMINATED` | Attestation: a reverse proxy terminates TLS in front of this process. | `false` |
| `AUDIT_LOG_ENCRYPTED_AT_REST` | Attestation: the audit log sits on encrypted storage. | `false` |
| `TLS_KEY_FILE` / `TLS_CERT_FILE` | Must be set together; a configured pair satisfies the ingress-TLS control. | unset |
| `CIRCUIT_BREAKER_THRESHOLD` | Failures inside the window before the breaker opens. | `10` |
| `CIRCUIT_BREAKER_WINDOW_MS` | The breaker's sliding window (floor 1000). | `60000` |
| `RATE_LIMIT_MAX` | Requests per window, per agent. | `60` |
| `RATE_LIMIT_WINDOW_MS` | The rate-limit window (floor 1000). | `60000` |

An **empty** value means unset: `.env.example` ships every key, so `POLICY_FILE=` must fall back to
the default rather than resolve to the current directory.

## Simplifications vs the TypeScript version

- **TLS terminates at a reverse proxy.** The TypeScript original can listen on HTTPS itself and has
  an `https-listener.test.ts` for it; neither this port nor the Python one does. PHP-FPM and
  `php -S` do not terminate TLS, and in any deployment worth the name nginx, Envoy or an ALB is in
  front anyway. `TLS_KEY_FILE` / `TLS_CERT_FILE` are still parsed and still validated as a pair,
  because the encryption-posture check treats a configured pair as a satisfied control — but nothing
  here opens an HTTPS socket, and `https-listener.test.ts` has no counterpart.
- **The rate-limit key is the verified JWT subject.** `@fastify/rate-limit` runs at `onRequest`,
  before the token is verified, so in practice it falls back to the client IP and every agent behind
  one NAT shares a budget. Here the limiter runs *after* authentication and is keyed on `sub`. The
  Python port made the same change.
- **`AGENT_TLS_TERMINATED=false` means false.** The TypeScript config uses `z.coerce.boolean()`,
  which follows JavaScript truthiness and reads the *string* `"false"` as `true`. For a
  security-posture attestation that is a footgun, not behaviour to reproduce.
- **A malformed body is a `400`.** The original casts the payload and lets the policy engine report
  a violation, producing a confusing `403` for what is really a malformed request.
- **The clock is injected.** `Date.now()` inside the breaker becomes a `Clock` port. The TypeScript
  suite reaches for `vi.useFakeTimers()`; here the fake is a constructor argument, so no global is
  patched, and the rate limiter gets the same treatment for free.
- **The policy file is read once, outside the engine.** `YamlPolicyEngine`'s TypeScript constructor
  reads the file itself, which forces its unit tests into an `Object.create` trick to get a
  file-free path. Splitting `PolicyFileLoader` from `PolicyMapper` keeps the mapper pure.
- **Two unused shapes are dropped.** `PipelineResult.upstreamResponse` is never set or read in the
  original, and the informational `allowedModels` / `maxTokens` JWT claims are never enforced.
  Modelling the latter would invite someone to enforce them, which would move policy back into the
  token — the opposite of the chapter's point.
- **Config and violations are typed.** Fourteen flat zod fields become four typed sections
  (`$config->limits->rateLimitMax` says which subsystem a knob belongs to), and a violation is a
  value object rather than a bare string, so the HTTP body and the audit record render it through
  one method instead of three ad-hoc joins.
- **A blocking firewall verdict always carries its reason.** `FirewallVerdict`'s constructor is
  private and `block()` requires a string, so the original's fallback violation text
  (`"Prompt injection detected"`) is unreachable here and is not carried.
- **An unknown route answers `404`, not `500`.** The error handler still never leaks a stack trace,
  but it distinguishes a routing failure — which describes the *request* — from an internal one.

## Production notes

How this would change at scale — deliberately *not* built here, because it would cost the reader the
one-pass readability that is this example's point:

- **TLS and HSTS belong to the reverse proxy.** This process does not terminate TLS, which is why
  `SecurityHeadersMiddleware` deliberately omits HSTS: promising a browser that HTTPS is permanent is
  a claim only the thing terminating it can keep. Set `AGENT_TLS_TERMINATED=true` once nginx/Envoy is
  genuinely in front, and let `policies.yml` decide (`action: block`) whether a missing attestation
  should stop the deployment.
- **Rate-limit and breaker state are in-process.** Two replicas mean two budgets and two breakers.
  Production wants Redis (`INCR` with an expiry, or a sorted set for a true sliding window) so the
  budget is shared, and a breaker whose state is either shared or per-replica *on purpose* rather
  than by accident.
- **The audit log is one file.** `file_put_contents(..., LOCK_EX)` is safe across processes on one
  host and useless across hosts. At scale the chain wants a single writer — an append-only stream, or
  a table with a monotonic sequence — because a hash chain with two concurrent writers is not a
  chain. Rotation must preserve the link: the first record of a new file has to carry the last
  `entryHash` of the old one, and `log_retention_days` is honoured by whatever rotates, never by the
  proxy, which only ever appends.
- **The firewall is a first gate, not a complete one.** Regex heuristics catch the phrasings people
  actually paste and nothing else. A real deployment pairs them with a classifier (and accepts the
  latency), keeps the patterns in the policy file under review, and treats the audit log — not the
  firewall — as the thing that catches what got through.
- **`HS256` means a shared secret.** Fine for one issuer; wrong the moment a second service mints
  tokens. Move to `RS256`/`EdDSA` with a JWKS endpoint and key rotation, and add `aud` / `iss`
  validation so a token minted for another service is not accepted here.
- **The policy file is loaded at startup and never reloaded.** That is deliberate — a request judged
  halfway through a file rewrite could not be explained afterwards. Hot reload, if you want it,
  should be an atomic swap of a fully-validated policy object, never a partial read.

## License

MIT — see [LICENSE](../../../LICENSE).
