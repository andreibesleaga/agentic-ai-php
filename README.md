# Agentic AI PHP

> **This repository is the experimental PHP translation of the companion code for the
> Wiley book [_Agentic AI Architectures: Multi-Agent System Patterns with TypeScript_](https://agenticaiarchitectures.com)
> (Andrei N. Besleaga, First Edition).**
>
> The canonical, print-locked source is
> [`agentic-ai-architectures`](https://github.com/andreibesleaga/agentic-ai-architectures)
> (TypeScript). This repo ports the same 17-chapter example set to PHP so
> practitioners working in that ecosystem can follow the book's patterns in a
> language they use daily. It is **not** print-referenced by the book itself —
> the TypeScript repo is. See also the sibling
> [`agentic-ai-python`](https://github.com/andreibesleaga/agentic-ai-python)
> replica, and [author's GitHub](https://github.com/andreibesleaga) for other
> related projects. The author's curated lists:
> [awesome-ai-php](https://github.com/andreibesleaga/awesome-ai-php) and
> [awesome-agentic-ai-js](https://github.com/andreibesleaga/awesome-agentic-ai-js).
>
> **Branches:** `main` is the released state and is locked. Same-major dependency
> updates and fixes land first on the
> [`updates`](https://github.com/andreibesleaga/agentic-ai-php/tree/updates) branch
> (`git switch updates` in a clone); `main` moves to it at each erratum release.

## Multi-Agent System Patterns — PHP replica

Every example sits in its own folder under [`examples/`](./examples/), keyed to
the chapter it accompanies, using **exactly** the same directory names as the
TypeScript original. Each example has a README that explains what it
teaches and how to run it. Chapters 3 and 10 began as pattern dictionaries and
now also ship runnable samplers, deliberately framework-free so the
coordination logic stays visible. Chapter 9 (`kaiban-distributed`, a distributed actor
platform) is excluded — see its README for why.

## Quick map

| Ch | Folder | Runnable | Stack / runtime |
| -- | ------ | -------- | --------------- |
| 1 | [`ch01-landscape`](examples/ch01-landscape/) | 3 sub-projects: `eco-pharma-redesigner`, `enterprise-risk-auditor`, `customer-support` | PHP 8.3 CLI + `google-gemini-php/client` · `openai-php/client` · Guzzle · **Laravel + official `laravel/ai`** (customer-support, nested app) |
| 2 | [`ch02-environment`](examples/ch02-environment/) | `agent-console` | PHP 8.3 CLI, stdlib only |
| 3 | [`ch03-agentic-patterns`](examples/ch03-agentic-patterns/) | `patterns-sampler` — 8 minimal pattern demos | PHP 8.3 + openai-php/client via OpenRouter (zero framework, offline-deterministic mock) |
| 4 | [`ch04-agentic-shift`](examples/ch04-agentic-shift/) | `research-loop` | PHP 8.3 + **official `anthropic-ai/sdk`** (ReAct loop driven by hand, not by the SDK's tool runner) |
| 5 | [`ch05-agentic-data`](examples/ch05-agentic-data/) | `memory-data` | PHP 8.3 + openai-php/client (chat + embeddings) |
| 6 | [`ch06-memory-patterns`](examples/ch06-memory-patterns/) | `experience-buffer` | PHP 8.3, zero deps (SumTree + JSON persistence) |
| 7 | [`ch07-reasoning-decision-patterns`](examples/ch07-reasoning-decision-patterns/) | `validation-reasoning-loop` | PHP 8.3 (vendored copy of Ch 6 buffer) + optional OpenRouter |
| 8 | [`ch08-kanban-pattern`](examples/ch08-kanban-pattern/) | `multi-agent-etl` | PHP 8.3 + **NeuronAI** (`neuron-core/neuron-ai`) Workflow/HITL |
| 9 | [`ch09-distributed-actor-model`](examples/ch09-distributed-actor-model/) | Excluded | README (exclusion stub) — links to the TS repo |
| 10 | [`ch10-team-archetypes`](examples/ch10-team-archetypes/) | `archetype-arena` — 4 team topologies + metrics comparison | PHP 8.3 + openai-php/client via OpenRouter (zero framework, offline-deterministic mock) |
| 11 | [`ch11-a2a-protocol`](examples/ch11-a2a-protocol/) | `concierge-vendor` | PHP built-in server (`php -S`) + **`andreibesleaga/a2a-php`** SDK (A2A v0.3.0) |
| 12 | [`ch12-mcp-protocol`](examples/ch12-mcp-protocol/) | `enterprise-telemetry` | PHP 8.3 + **official `mcp/sdk`** (stdio server + client) |
| 13 | [`ch13-advanced-agentic`](examples/ch13-advanced-agentic/) | `personal-agent` | PHP 8.3 + **official `anthropic-ai/sdk`** + MCP filesystem via `mcp/sdk` (CLI-only) |
| 14 | [`ch14-observability-testing-economics`](examples/ch14-observability-testing-economics/) | `observable-agent` | PHP 8.3 + openai-php/client via OpenRouter + **official `anthropic-ai/sdk`** (verifier) + **`open-telemetry/sdk`** |
| 15 | [`ch15-governance`](examples/ch15-governance/) | `compliance-proxy` | PHP 8.3 + Slim 4 + firebase/php-jwt + symfony/yaml |
| 16 | [`ch16-future-scalable-evolving`](examples/ch16-future-scalable-evolving/) | `hybrid-agent` | PHP 8.3 + PDO SQLite + **official `mcp/sdk`** (Streamable-HTTP) |
| 17 | [`ch17-ethics-alignment-sustainability`](examples/ch17-ethics-alignment-sustainability/) | `AgenticMedicalImagingHelper` | PHP 8.3 + `google-gemini-php/client` + GD, **NeuronAI `Workflow`** fan-out/fan-in |

## Status

Implemented. Every runnable example ships working source, a test suite that
passes **with no API keys set**, and a CLI entry point that exits 0 keyless.
Chapter 9 is excluded by design (see its README). Run `composer test` for the
offline suite, `composer smoke` to prove the keyless invariant end to end, and
`composer check` for the full gate set (code style, PHPStan level 9, PHPMD
complexity limits, Rector drift detection, tests).

## Conventions

- **Offline-deterministic fallback invariant.** Every example runs its full
  test suite **keyless** — every LLM touchpoint goes through a per-example
  `Llm` module: no key → deterministic template output; key present but the
  call fails → same template (never crash). Live end-to-end runs go through a
  gitignored local `.env` with real keys — the live path is a first-class,
  tested mode, not an afterthought, but it is never required for `phpunit`
  to pass.
- **Injectable clocks.** Anything time-based (Ch 5 memory decay, Ch 15
  circuit breaker) takes an injectable clock/`now` so tests are deterministic
  and never depend on wall-clock time.
- **`live` group excluded by default.** PHPUnit tests that hit a real network
  endpoint are tagged `@group live` and excluded by `phpunit.xml`'s
  `<exclude>` — run them explicitly with `--group live` once real keys are in
  place (most suites also need `RUN_LIVE_TESTS=1`; each example's README says which).
- **Each example reads only its own `.env`.** Copy that example's
  `.env.example` to `.env` in the same folder; there is no root `.env`.
- **`declare(strict_types=1);` everywhere.** Every PHP file in every example
  opens with it.
- **Official provider SDKs, behind a seam.** Each provider is reached through
  a maintained PHP SDK (the official one where it exists) behind a small
  per-example client interface, the offline-fallback seam described above; see
  [KNOWN-DIFFERENCES → Provider SDKs](./KNOWN-DIFFERENCES.md#provider-sdks).
- **Mandated PHP AI libraries**: Ch 11
  uses the author's own [`andreibesleaga/a2a-php`](https://packagist.org/packages/andreibesleaga/a2a-php)
  Agent2Agent (A2A) SDK; Ch 8 uses [NeuronAI](https://www.neuron-ai.dev/)
  (`neuron-core/neuron-ai` — note the org rename; the old `inspector-apm/...`
  name is abandoned) for Workflow/HITL orchestration; Ch 1 `customer-support`
  is a minimal **Laravel** app using the official `laravel/ai` SDK — the one
  nested-app exception with its own `composer.json`, tested via
  `php artisan test` instead of the root `phpunit.xml`; and all MCP examples
  (Chs 12, 13, 16) use the **official PHP MCP SDK**
  ([`mcp/sdk`](https://github.com/modelcontextprotocol/php-sdk)) for both
  server (stdio + Streamable HTTP) and client.

## Verified toolchain (target baseline)

| Tool | Version | Notes |
| ---- | ------- | ----- |
| PHP | 8.3+ | `declare(strict_types=1)` everywhere; matrix-tested on 8.3 and 8.4 in CI (8.5 advisory); tested on 8.3.29; 8.3.6 crashes in one ch13 test |
| Composer | latest 2.x | one root `composer.json`; the sole exception is Ch 1 `customer-support`, a nested Laravel app with its own manifest |
| PHPUnit | 11.5.58 | one `<testsuite>` per chapter; `live` group excluded by default |
| PHPStan | **level 9** | run over `examples/`; forces every `mixed` from a wire or file to be narrowed before use |
| PHPMD | complexity ruleset | cyclomatic < 8, methods < 30 lines, via `./scripts/phpmd.sh` |
| php-cs-fixer | PSR-12 + five rules | strict types, short arrays, ordered and no unused imports, trailing commas; run over `examples/` except the nested Laravel app |
| Rector | drift detector | `--dry-run` only; a suggested rewrite means the code has drifted from the idioms this repo teaches |
| Infection | 0.35.12 | mutation testing via `composer mutate`; `infection.json5` sets MSI >= 85 % and covered MSI >= 90 %; not part of `composer check` or CI |

The two lockfiles — the root `composer.lock` and the nested
`examples/ch01-landscape/customer-support/composer.lock` — are the reproducible
surface of this repo: `composer install` (what CI runs) is the supported way to
set it up and gives you exactly the dependency set these examples were verified
against. `composer update` moves that set and is not something a reader needs to
run. `main` is the released state (the newest `v1.x` tag; first release `v1.0.0`, 1 Dec 2026) and is locked, like the
TypeScript repo; it moves only by a fast-forward from `updates` when an erratum is
released. All pull requests go to `updates`.

## Differences from the TypeScript original

See **[KNOWN-DIFFERENCES.md](./KNOWN-DIFFERENCES.md)** for the repo-wide divergences, the
provider-SDK situation, the libraries with no PHP equivalent, and the cross-language equivalences
that were verified rather than assumed. Each example additionally carries its own
*Simplifications vs the TypeScript version* section, and each chapter folder except
`ch11-a2a-protocol` and `ch14-observability-testing-economics` a short `THEORY.md`.

- [Failure modes](docs/FAILURE-MODES.md): what each example does when a call, an output or an input fails, and the test that shows it.

## Install

You need PHP 8.3 or later with the `curl`, `gd`, `mbstring` and `pdo_sqlite` extensions, and
Composer 2:

```bash
git clone https://github.com/andreibesleaga/agentic-ai-php.git   # the released state (main)
cd agentic-ai-php
git switch updates                                                      # optional: the latest patched dependencies
composer install                                                        # every example except the nested app
(cd examples/ch01-landscape/customer-support && composer install)      # the nested Laravel app
```

## Verifying this repo

```bash
composer test        # full offline suite — keyless, no network
composer smoke       # every CLI entry point exits 0 with all API keys unset
composer check       # cs-fixer + PHPStan 9 + PHPMD + Rector drift + tests
./scripts/live.sh    # the `live` group; reads keys from the .env files of a TypeScript-repo checkout (TS_REPO=<path>), exits 2 without it
(cd examples/ch01-landscape/customer-support && composer install && php artisan test)   # the nested Laravel app
```

CI (`.github/workflows/ci.yml`) runs on pushes and pull requests to `updates` and on
manual dispatch, with every provider key set to empty. Dependabot proposes same-major updates once
a quarter, as a grouped pull request against `updates` (releases at least 7 days old). Every Monday
`.github/workflows/weekly.yml` starts this CI on `updates`, so the full offline suite runs there; a
failing run opens an issue. In that scheduled run a new advisory is reported as a warning and is
cleared at the next quarterly update; on every push and pull request the audit must pass. Each CI
run covers:
PHPUnit and the smoke run on PHP 8.3 and 8.4 (8.5 advisory, allowed to fail);
PHPStan, PHPMD, php-cs-fixer, Rector and `composer audit` on 8.3; and
`php artisan test`, Larastan and Pint for the nested Laravel app. The test job also runs
`composer validate --strict --no-check-all` (the manifests pin exact versions on purpose) and a
syntax check of every example file; the nested app's manifest and lockfile get their own
`composer validate` and `composer audit`.

## License

MIT — see [LICENSE](./LICENSE). Same copyright holder as the TypeScript
original. Unlike the TypeScript repository, no folder here carries its own
LICENSE: the MIT licence covers everything, including the
`AgenticMedicalImagingHelper` port, which the sole copyright holder relicensed from the
TypeScript original's GPL v3.

## Using these examples beyond learning

This is teaching code for the book, not a product. Whoever uses an example in a service
is its deployer under the EU AI Act; whoever places it on the market or puts it into service under their own name is also its provider (Article 3(3) and 3(4)). Article 50 (in force since 2 August 2026) means telling people they are talking to an AI
system and marking generated content. Article 4 is AI literacy. Use no real personal data (GDPR). The security
notes are in [SECURITY.md](./SECURITY.md), and the failure behaviours in
[docs/FAILURE-MODES.md](./docs/FAILURE-MODES.md). This is not legal advice.
