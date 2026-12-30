# Changelog — `updates` branch

All notable changes on the `updates` branch relative to the print-era baseline (tag `v1.0.0-print`,
21 October 2026). `main` is fast-forwarded to the verified `updates` tree after each verification,
so `main` and `updates` differ only while a verification is in progress.

The format is loosely based on [Keep a Changelog](https://keepachangelog.com/). Dates are ISO-8601.

## [Unreleased]

### Security

- **Dependencies, same major:** `slim/slim` 4.16.2 → 4.16.3. This clears the advisory about XML request
  bodies (GHSA-h797-3cr3-pc3x). No example code changed.
- **Dependencies, same major:** `slim/psr7` 1.8.2 → 1.9.0 in the root lock file. This clears the three
  advisories `composer audit` reported on 21 Dec 2026 (GHSA-4527-qqg9-hmh2, GHSA-qjg3-3jm7-c72h,
  GHSA-wpq2-j7jw-g9rq; medium or low severity). No example code changed.

## [1.0.3] — 2026-12-11

Erratum release: `main` is fast-forwarded to this state and tagged `v1.0.3`.

### Security

- **Dependencies, same major:** in the nested Laravel app (ch01 customer-support)
  `laravel/framework` 13.44.1 → 13.46.0 and `guzzlehttp/guzzle` 8.6.2 → 8.6.4; in the root lock
  file `guzzlehttp/guzzle` 7.17.0 → 7.17.4, `guzzlehttp/psr7` 2.13.6 → 2.13.7 and `nesbot/carbon`
  3.13.1 → 3.15.2 (`symfony/polyfill-time` 1.42.0 is new there; Carbon 3.15 requires it). This
  clears the advisories `composer audit` reported on 11 Dec 2026: ten on Laravel, two on Carbon and
  two on Guzzle, of medium or low severity. No example code changed.

### Changed

- `README.md`: the introduction links to the `updates` branch.

## [1.0.2] — 2026-12-08

Erratum release: `main` is fast-forwarded to this state and tagged `v1.0.2`.

### Fixed

- **ch01 enterprise-risk-auditor:** the live fetch of the vendor's security page calls Firecrawl's
  v2 API (`POST https://api.firecrawl.dev/v2/scrape`). Firecrawl's v1 API ends on 10 December 2026
  (HTTP 410 afterwards); a call to it would fail and the audit would run without the live page.
  The request and the reply are the same on v2. `FirecrawlScraper::BASE_URL`, two tests,
  `.env.example` and the example's documents changed; no dependency moved.

## [1.0.1] — 2026-12-06

Erratum release: `main` is fast-forwarded to this state and tagged `v1.0.1`.

### Changed

- Dependencies moved within their current major versions, the weekly group of 1 December 2026:
  `anthropic-ai/sdk` 0.40.0 → 0.61.0, `firebase/php-jwt` 7.0.0 → 7.2.2, `google-gemini-php/client`
  2.7.4 → 2.8.0, `guzzlehttp/guzzle` 7.15.2 → 7.17.0, `mcp/sdk` 0.7.1 → 0.10.0,
  `neuron-core/neuron-ai` 3.15.26 → 3.17.2, `open-telemetry/sdk` 1.15.0 → 1.17.0,
  `openai-php/client` 0.20.1 → 0.22.0, `slim/psr7` 1.8.0 → 1.8.1, `slim/slim` 4.15.2 → 4.15.3,
  `symfony/yaml` 7.4.23 → 7.4.24, `vlucas/phpdotenv` 5.6.4 → 5.8.1; development tools
  `php-cs-fixer` 3.95.32, `infection` 0.35.12, `phpstan` 2.3.7, `phpunit` 11.5.58, `rector` 2.8.5.
- **ch01 customer-support (nested Laravel app):** `laravel/ai` 0.10.2 → 0.11.3, `laravel/framework`
  13.40.0 → 13.43.0, `larastan` 3.15.0, `pint` 1.32.3, `mockery` 1.6.15, `collision` 8.9.6,
  `phpunit` 12.5.45.
- **`mcp/sdk` 0.10.0 moved its classes** into the `Mcp\Schema`, `Mcp\Client` and `Mcp\Server`
  namespaces. The three examples that use it (ch12 `enterprise-telemetry`, ch13 `personal-agent`,
  ch16 `hybrid-agent`) import `Mcp\Client\Client`, `Mcp\Server\Server`,
  `Mcp\Server\Capability\…`, `Mcp\Server\Exception\ToolCallException` and
  `Mcp\Client\Exception\RequestException`; their READMEs name the new classes. Behaviour is unchanged.
  Two tests follow the SDK: a `tools/call` without arguments sends `{}` (the SDK refuses a JSON
  array), and the schema-violation test reads the new wording of the `-32602` message.
- ch04 `research-loop`: `AnthropicClient` accepts the empty object the newer `anthropic-ai/sdk`
  serialises for a block without fields. ch03 `patterns-sampler`: `FiveStepLoop::applyAction()`
  rebuilds its `dirty` list on a write, so the stricter PHPStan can prove the type.
- `rector.php`: Rector 2.8 renamed rules this repository had already reviewed and muted; the new
  names are muted for the same reasons, and four entries for removed rules are gone. No example
  file was rewritten.
- **OpenRouter model defaults are now rolling aliases.** OpenRouter stopped serving
  `google/gemini-2.5-flash` and `google/gemini-2.5-pro` in December 2026, so live mode failed for a
  reader who set only a key. The defaults in ch03 `patterns-sampler`, ch07 `validation-reasoning-loop`,
  ch10 `archetype-arena`, ch11 `concierge-vendor`, ch12 `enterprise-telemetry`, ch14 `observable-agent`
  and ch16 `hybrid-agent` (code, `.env.example`, tests, READMEs, `llms.txt`) are now
  `google/gemini-2.5-flash` → `~google/gemini-flash-latest`, `google/gemini-2.5-pro` →
  `~google/gemini-pro-latest`, `google/gemini-2.5-flash-lite` and `anthropic/claude-haiku-4.5` →
  `~anthropic/claude-haiku-latest`, `openai/gpt-4o-mini` → `~openai/gpt-mini-latest`. An alias always
  points to the newest model of its family; set the variable to pin a model. Direct-provider ids
  (`gemini-2.5-pro`, `claude-haiku-4-5`, `gpt-4o`, `gpt-4o-mini`) are unchanged.
- ch03 `patterns-sampler`: the model call asks for up to 4096 reply tokens (was 1024). A reasoning model
  can spend the smaller budget on thinking alone and return an empty reply.
- Dependabot proposes updates once a quarter instead of weekly (`interval: "quarterly"`, same-major
  only, 7-day cooldown). The offline suite still runs every Monday on `updates` and a failing run
  opens an issue.
- CI: in a scheduled or manual run (`workflow_dispatch`) the two `composer audit` steps report an
  advisory as a warning and open no issue; on a push or pull request the audit still fails the job,
  and so does any other failure of the audit in every kind of run.

### Security

- **ch01 customer-support (nested Laravel app):** `laravel/framework` 13.43.0 → 13.44.1 (advisory
  GHSA-c25c-x5r7-2v5m). Nine packages move, all inside their major version.

## [1.0.0] — 2026-12-01

First public release. `main` is the released state (tag `v1.0.0`) and is locked; it moves only by a
fast-forward from `updates` when an erratum is released.

### Security

- Root lockfile, advisory fixes within the current major versions: `symfony/yaml` 7.4.21 → 7.4.23,
  `symfony/filesystem` 7.4.21 → 7.4.24, `symfony/config` 7.4.15 → 7.4.24, `symfony/process`
  7.4.22 → 7.4.24, `symfony/deprecation-contracts` 3.7.1 → 3.8.1. `composer audit` reports no advisories.
- **ch01 customer-support (nested Laravel app):** `laravel/framework` 13.37.0 → 13.40.0,
  `symfony/filesystem` 7.4.15 → 7.4.24, `symfony/http-foundation` 7.4.21 → 7.4.24,
  `symfony/http-kernel`, `symfony/mailer` and `symfony/routing` 7.4.15 → 7.4.24. `composer audit`
  reports no advisories.

### Added

- Dependabot: a weekly grouped pull request against `updates`, for both lockfiles and the GitHub Actions
  (same major version only for Composer, releases at least 7 days old).
- `.github/workflows/weekly.yml`: every Monday it starts the CI on `updates`. A failed run opens an issue
  assigned to the maintainer; a green run closes it.
- `CITATION.cff`, and `homepage`, `support` and `keywords` in `composer.json`.
- Links to the author's curated lists in the README. The licence note for the
  `AgenticMedicalImagingHelper` port (the TypeScript original is GPL v3; this port is MIT).

### Changed

- CI: read-only workflow permissions, the actions pinned by commit SHA, the scheduled trigger moved to
  `weekly.yml`, and the `audit-updates` job removed (the same audits run in the normal jobs).
- The book-site link is https://agenticaiarchitectures.com.
- `scripts/smoke.sh`, `scripts/phpmd.sh` and `scripts/live.sh` no longer look for a machine-specific PHP
  build; they use `PHP_BIN` or `php` on `PATH`.
- README and CONTRIBUTING describe the branches and the weekly automation as they are after the release.

## [updates] — 2026-10-30

### Fixed

- **ch03 patterns-sampler, ch10 archetype-arena:** a failed live call now continues from the
  example's own script (`FallbackLlm`), so the offline-fallback invariant in the root README holds in
  every example.
- **ch11 concierge-vendor:** the run banner reports `offline template` when `OPENROUTER_API_KEY` is
  set but empty, the same rule the `Llm` class applies.
- **ch15 compliance-proxy:** the documented proxy command binds to `127.0.0.1`; the development token
  is marked as such.
- **ch01 customer-support (nested Laravel app):** `symfony/mime` 7.4.22 (CVE-2026-45070).
- **ch13 personal-agent:** `pairing.json` and `agent-home/private/` are ignored by git.
- `composer check` passes on a default PHP setup; `scripts/phpmd.sh` skips the nested app's vendor
  tree; the unused `test:unit` script is gone (phpunit.xml has no unit suite).

### Changed

- Every Composer constraint is pinned to the version in `composer.lock`; the platform constraint is
  `php: ^8.3`; `composer validate --strict --no-check-all` is the manifest check. `infection/infection`
  is a dev dependency (`composer mutate`). `andreibesleaga/a2a-php` lock refreshed to 0.9.6-beta.
- The root `.env.example` is removed: no code reads a root `.env`; each example ships its own.
- `scripts/smoke.sh` fails when no entry point matches its filter and labels the nested Laravel app.
- CI runs on `main` and `updates`, audits the nested Laravel lock and gates the nested app's tests.

### Docs

- Audit fixes of 29–30 October 2026: examples index, dependency versions (`mcp/sdk` 0.7.1), test
  counts, coverage claims, CI description, KNOWN-DIFFERENCES, install and verification sections.
- `SECURITY.md` and `CONTRIBUTING.md` added (branch policy: `main` is the verified tree, every change
  goes to `updates`).
- Code comments and configuration stand alone without references to private planning documents.
- The book citation uses the title-page byline, Andrei N. Besleaga.
