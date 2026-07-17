# compliance-proxy

Chapter 15 — Security, Governance & Compliance. PHP replica of
[`ch15-governance/compliance-proxy`](https://github.com/andreibesleaga/agentic-ai-architectures/tree/main/examples/ch15-governance) in the
[TypeScript original](https://github.com/andreibesleaga/agentic-ai-architectures).

## What it demonstrates

The framework-agnostic domain + infrastructure + application layers ported ~1:1: policy engine, circuit breaker (with an injectable clock), audit logger, semantic firewall, YAML policy engine, sliding-window breaker, PII detector, encryption-policy validator, heuristic firewall, and request pipeline. Planned PHP approach: Slim 4 + `slim/psr7` as the adapter layer, `firebase/php-jwt` for JWT, `symfony/yaml` for policy files, curl/Guzzle for the upstream call.

## Simplifications vs the TypeScript version

- The HTTPS-listener test is dropped — TLS terminates at a reverse proxy in this replica, same decision as the Python port.
- Integration tests run via in-process PSR-7 requests instead of a real socket.

## Status

Scaffold only — no implementation yet. This README documents the intended
shape; see [`PYTHON-PHP-REPLICATION-PLAN.md`](../../../../PYTHON-PHP-REPLICATION-PLAN.md)
§6 for the full port specification.

## Run offline (pending implementation)

```bash
# from the repo root, once implemented:
php examples/ch15-governance/compliance-proxy/src/main.php
```

No API keys required — the offline-deterministic fallback path runs by
default (see the root README's Conventions section).

## Run live (pending implementation)

```bash
cp examples/ch15-governance/compliance-proxy/.env.example examples/ch15-governance/compliance-proxy/.env
# fill in real keys, then:
php examples/ch15-governance/compliance-proxy/src/main.php
```

## Test (pending implementation)

```bash
vendor/bin/phpunit --testsuite ch15
```

Live tests (tagged `@group live`) are excluded by default; run them
explicitly with `vendor/bin/phpunit --group live` once real keys are set in
a local `.env`.

## Environment variables

- `UPSTREAM_API_KEY` — Required — forwarded to the upstream provider.
- `JWT_SECRET` — Required — signs/verifies proxy-issued JWTs.
- `PORT` — Optional — listen port.
- `UPSTREAM_URL` — Optional — upstream base URL.
- `POLICY_FILE` — Optional — YAML policy file path.
- `AUDIT_LOG_FILE` — Optional — audit log output path.
- `CIRCUIT_BREAKER_THRESHOLD` — Optional — failures before the breaker trips.
- `CIRCUIT_BREAKER_WINDOW_MS` — Optional — sliding window duration.
- `RATE_LIMIT_MAX` — Optional — requests per window.
- `RATE_LIMIT_WINDOW_MS` — Optional — rate-limit window duration.
