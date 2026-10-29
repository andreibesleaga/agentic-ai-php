# Chapter 15 — Security, Governance & Compliance

*Short orientation for the PHP port. Summarised in this repository's own words.*

## The core idea

An agent that can call tools is an agent that can be talked into calling the wrong one. The chapter's
answer is not "trust the agent more carefully" but **move governance off the agent entirely** — into
the network path, where it applies to every agent and every model call whether or not the agent's
author remembered to ask for it. Three properties make that worth doing. It **cannot be skipped**,
because the provider key sits behind it and the agent has none of its own. It is **policy, not
code** — the rules live in `policies.yml`, so changing what an agent may do is an edit and a restart,
not a release. And it **leaves evidence**: every decision, allowed or blocked, appends a hash-chained
record, so editing one line breaks every link after it (EU AI Act Art. 12 record-keeping at its
smallest).

## How it applies to this chapter's example

`compliance-proxy/` speaks the OpenAI chat-completions protocol, so an agent points its base URL at
the proxy and nothing else changes. `src/Application/RequestPipeline.php` is the ordered chain that
runs before any byte leaves for the provider: **JWT identity → rate budget → circuit breaker →
semantic firewall → policy engine → upstream**, with an append-only hash-chained record written on
every path. Order is the design. Identity comes first, so the rate-limit key, the role and the
`agentId` in the audit record all derive from a *verified* signature rather than a settable header;
the breaker is next, so a flaky upstream costs one comparison instead of a regex sweep; the firewall
precedes the policy engine, so an injection attempt never reaches the rules; and "decide" and
"record" are separate methods precisely so no future branch can return without an audit entry.

`Domain/CircuitBreaker.php`, `Infrastructure/PiiDetector.php` and `Domain/SemanticFirewall.php` (with
`Infrastructure/HeuristicFirewall.php`) stay **hand-rolled on purpose**: each is one short class (11 to
70 lines), and those lines are the lesson — a dependency that hid them would teach nothing. The firewall is
heuristics, not a model: cheap, deterministic, explainable in the audit log, reviewable by a human,
and a *first* gate rather than a complete one.

## The three ports side by side

| | TypeScript (original) | Python | PHP (this repo) |
| --- | --- | --- | --- |
| HTTP framework | **Fastify 5** + plugins (`@fastify/jwt`, `rate-limit`, `helmet`) | **FastAPI** + middleware | **Slim 4** + `slim/psr7`, guards as explicit collaborators |
| Test driver | `app.inject()` | `TestClient` | in-process PSR-7 handed to `App::handle()` |
| Upstream call | `global.fetch` | `httpx.AsyncClient` | injected **PSR-18** client (Guzzle in production) |
| JWT | `@fastify/jwt` | `pyjwt` | `firebase/php-jwt`, `HS256` pinned |
| Policy file | `js-yaml` | `PyYAML` + pydantic | `symfony/yaml` + a typed `ArrayReader` |
| Config validation | `zod` | `pydantic-settings` | `ConfigLoader` over a plain env array |
| Rate-limit key | client IP (the plugin runs before the token is verified) | verified JWT `sub` | verified JWT `sub` |
| Clock | `Date.now()` inline, `vi.useFakeTimers()` in tests | injected callable | injected `Clock` port (`FixedClock` / `MonotonicClock`) |
| Layout | `domain` / `application` / `adapters` / `infrastructure` | same | `Domain` / `Application` / `Infrastructure` |

`policies.yml` is **byte-identical across all three ports**, and so is the on-disk audit record —
same field names, same order, same omission of absent optionals. The hash chain is computed over that
serialisation, so a log written by any one implementation verifies under the other two: evidence only
one runtime can read is not evidence. The PHP port's divergences all turn an implicit assumption into
an injected seam — the clock is a constructor argument rather than a global, the environment is a
parameter rather than `getenv()`, `AGENT_TLS_TERMINATED=false` means false (zod's `coerce.boolean()`
reads `"false"` as `true`, a footgun for a security attestation), and a malformed body is a `400`
rather than a `403` for a policy violation it never really committed.
