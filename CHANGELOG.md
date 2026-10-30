# Changelog — `updates` branch

All notable changes on the `updates` branch relative to the print-era baseline (tag `v1.0.0-print`,
21 October 2026). `main` is fast-forwarded to the verified `updates` tree after each verification,
so `main` and `updates` differ only while a verification is in progress.

The format is loosely based on [Keep a Changelog](https://keepachangelog.com/). Dates are ISO-8601.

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
