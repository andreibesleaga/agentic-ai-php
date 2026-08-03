# agent-console (PHP, Chapter 2 — Setting Up the Practitioner's Environment) — Product Design

> Companion document for **Chapter 2** of *Agentic AI Architectures: Multi-Agent System Patterns with TypeScript*, PHP port. The product here is a *practitioner environment check* rather than an agent.
>
> Ported from the TypeScript original's [`examples/ch02-environment/docs/PRODUCT.md`](https://github.com/andreibesleaga/agentic-ai-architectures/tree/main/examples/ch02-environment/docs/PRODUCT.md), whose product is the whole pnpm + Turborepo workstation. This port's scope is deliberately narrower — see §7.

## 1. Summary

A stdlib-only PHP CLI that answers one question: *is this machine ready to run the rest of the book's PHP examples?* It prints an ordered report — interpreter version against the 8.3 floor, Composer on `PATH`, the extensions the examples need, the environment variables they read (with the TypeScript workstation's local-model defaults), and a short, non-fatal probe for a local Ollama daemon.

The report **always exits 0**. It is a diagnostic, not a gate: every example in this repository already ships a deterministic offline fallback, so nothing here should block a reader who has not installed Ollama or set an API key.

Adds **zero dependencies** — only the Composer autoloader.

## 2. PRD — Product Requirements

- **Audience.** A reader of Chapter 2 setting up a local environment that will run the PHP examples from Chapter 3 onward.
- **Problem.** Local environments diverge enough between machines to turn a sound design into a fragile workflow. The two failures that actually bite PHP readers are an interpreter below the floor and a missing extension — both produce confusing errors several chapters later, not at the point of failure.
- **Goals.** (a) one command, no arguments, no configuration; (b) every optional capability reported rather than assumed; (c) never echo a secret; (d) never fail because something optional is absent; (e) fully deterministic under test.
- **Non-goals.** Installing anything, mutating the machine, calling a hosted model, or acting as a CI gate. Reproducing the TypeScript workstation's Dev Container / Docker Compose / Continue configuration — those are language-neutral and already documented upstream (§7).
- **Acceptance criteria.** (a) `php examples/ch02-environment/agent-console/bin/main.php` exits 0 on a machine with no keys, no Ollama and no network; (b) every check appears in the report with one of `OK` / `MISSING` / `TOO OLD` / `UNREACHABLE` / `SKIPPED`; (c) a present API key is reported as present and never printed; (d) the whole test suite passes without reading the host environment or opening a socket.

## 3. SPEC — Functional & Non-Functional

**Functional**

- `src/Status.php` — the five verdicts, as a backed enum.
- `src/CheckResult.php` — one report line (name, status, detail).
- `src/Runtime.php` — interpreter version + loaded extensions, as injected data.
- `src/LocalModels.php` — the resolved Ollama host and model tiers, and the documented defaults as constants.
- `src/ToolchainChecks.php` — the machine questions: `php-version`, `composer`, `php-extensions`.
- `src/EnvironmentChecker.php` — the configuration questions (env-var table, connectivity) plus report assembly.
- `src/EnvironmentReport.php` — the finished value, with a `check(name)` lookup.
- `src/ReportRenderer.php` — the aligned text output.
- `src/BinaryLocator.php` / `src/PathBinaryLocator.php` — the `which`-style seam and its real implementation.
- `src/ConnectivityProbe.php` / `src/OllamaProbe.php` — the network seam and its real implementation.
- `bin/main.php` — the only file that consults the real machine.

**Non-functional**

- PHP 8.3+, no framework, zero dependencies beyond the Composer autoloader.
- PHPStan level 9, PHPMD complexity ruleset, PSR-12 — all clean.
- Determinism is a hard requirement: no `PHP_VERSION`, no `$_ENV`, no `getenv()` and no socket call anywhere outside `bin/main.php`.
- The connectivity probe has a 0.5 s timeout so the console stays responsive when nothing is listening.

**Out-of-scope**

- Any hosted-model call; any installation or mutation of the host; the TypeScript workstation's container/editor configuration.

## 4. User Stories

1. *As a reader starting Chapter 2, I want one command that tells me whether my machine is ready, so that I find problems now rather than in Chapter 7.*
   - Given `php examples/ch02-environment/agent-console/bin/main.php`, when the process runs, then every check prints with a verdict and the process exits 0.

2. *As a reader without an API key, I want the tool to tell me that this is fine, so that I do not go looking for a key I do not need.*
   - Given no `OPENAI_API_KEY` and no `OPENROUTER_API_KEY`, when the report runs, then both are `MISSING` with the detail "optional, offline fallback used" and the exit code is still 0.

3. *As a reader who pastes terminal output into an issue, I want to know my key was never printed.*
   - Given `OPENROUTER_API_KEY` is set, when the report runs, then the detail is exactly `set (value redacted)` and the value appears nowhere in the output.

4. *As a reader running a local model, I want to know whether Ollama is actually answering.*
   - Given a daemon on `OLLAMA_HOST`, when the report runs, then `ollama-connectivity` is `OK`; given no daemon, it is `UNREACHABLE` and the run still succeeds.

5. *As a test author, I want the suite to be independent of the machine running it.*
   - Given `php vendor/bin/phpunit --testsuite ch02`, when the suite runs, then every check is driven by an injected environment, `Runtime`, `BinaryLocator` and `ConnectivityProbe` — the assertions are identical on any laptop and in CI.

## 5. Architecture

```
bin/main.php ──reads the real machine once──┐
                                            ▼
                        ToolchainChecks (Runtime, BinaryLocator)
                                            │
                                            ▼
   EnvironmentChecker ── env table ──▶ EnvironmentReport ──▶ ReportRenderer ──▶ stdout
            │
            └── ConnectivityProbe (optional, 0.5 s, never fatal)
```

Dependencies point one way. `EnvironmentChecker` and `ToolchainChecks` know nothing about `getenv()`, `PHP_VERSION`, the filesystem or the network — those live behind `Runtime`, `BinaryLocator` and `ConnectivityProbe`, which is precisely why the offline invariant is testable rather than merely asserted.

Diagrams for the wider Chapter 2 product (the TypeScript workstation) are in the TypeScript original's `docs/`; this port's architecture is the box diagram above.

## 6. Implementation Map

| Chapter primitive | Implementation |
|---|---|
| Runtime version floor | `ToolchainChecks::PHP_FLOOR` (`8.3`, matching the repo's `composer.json`) |
| Toolchain presence (`pnpm --version` in the TS shell script) | `ToolchainChecks` + `PathBinaryLocator` → the `composer` check |
| Required capabilities | `ToolchainChecks::REQUIRED_EXTENSIONS` → the `php-extensions` check |
| Environment contract | `EnvironmentChecker::CONFIG_VARS` / `SECRET_VARS` |
| Local-first model defaults (`docker-compose.yml` + `.continue/config.yaml`) | `LocalModels` constants — the exact TypeScript values |
| Local model reachability (`scripts/pull-models.sh` assumes it) | `ConnectivityProbe` → `OllamaProbe` against `/api/tags` |
| "A diagnostic, not a gate" | `bin/main.php` exits 0 unconditionally |

## 7. Scope note vs the TypeScript original

The TypeScript product is a whole workstation: a pnpm workspace, a Turborepo task graph, a Dev Container, a Docker Compose Ollama service, a Continue IDE config, and three bootstrap shell scripts. Only one part of it is a program a reader *runs*: `apps/agent-console`. That is what this port reproduces, and it absorbs the shell script's prerequisite checks in the process, because PHP has no workspace to shell out to.

The container/editor configuration is deliberately not duplicated — it is language-neutral, and a PHP reader who wants the same reproducible editor or containerised Ollama uses the TypeScript workspace's files unchanged. That is also why this port keeps the TypeScript's exact model names and port: a reader running `docker compose up -d ollama` there gets a daemon this console finds here.

## License

MIT — see [LICENSE](../../../../LICENSE).
