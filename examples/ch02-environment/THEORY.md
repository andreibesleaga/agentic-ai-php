# Chapter 2 — Setting Up the Practitioner's Environment

*Short orientation for the PHP port. Summarised in this repository's own words.*

## The core idea

Agentic work fails early and confusingly when the machine under it is not ready — an interpreter
below the floor, a missing extension, a model daemon nobody started. The chapter's answer is a
**readiness report**: ask each question explicitly, print the answer, and never block. It is a
diagnostic, not a gate, so it always exits 0.

## How it applies to this chapter's example

`agent-console/` is the whole chapter. It answers, in order: interpreter version floor, package
manager on `PATH`, required extensions, configuration variables (each with a documented default),
optional secrets (presence only — the value is never echoed), and a short-timeout local-Ollama
probe. The teaching point is the **seam discipline**: `Runtime`, `BinaryLocator` and
`ConnectivityProbe` are injected, so `bin/main.php` is the only file that touches the real machine
and the suite is deterministic on any laptop. Every later chapter applies that same seam to LLM
calls.

## The three ports side by side

| | TypeScript (original) | Python | PHP (this repo) |
| --- | --- | --- | --- |
| Shape | pnpm + Turborepo workspace; the app is `apps/agent-console` | one script pair, `src/environment_report.py` + `src/main.py` | one CLI, `src/` (12 small classes) + `bin/main.php` |
| Dependencies | none at runtime (tsx / vitest only) | stdlib only (`urllib`, `shutil.which`) | stdlib only — the Composer autoloader and nothing else |
| Interpreter check | `scripts/check-prereqs.sh` (shell) | `PYTHON_FLOOR = (3, 11)` in `environment_report.py` | `ToolchainChecks` — floor 8.3 |
| Toolchain check | shell: `pnpm --version`, `docker info` | `uv` on `PATH` via `shutil.which` | Composer on `PATH` via `PathBinaryLocator`, plus `json`/`mbstring`/`curl` |
| Statuses | none — `environment-report.ts` only renders resolved values | `Status` `StrEnum`: OK / MISSING / TOO OLD / UNREACHABLE / SKIPPED | `Status` backed enum, same five cases |
| Connectivity probe | absent | `probe_ollama()` over `urllib`, injected | `OllamaProbe` (GET `/api/tags`, 0.5 s), injected behind `ConnectivityProbe` |
| Workspace fields | `packageManager`, `workspaceLayout` are reported | dropped | dropped — replaced by real checks |
| Exit code | 0 | 0 | 0 |

Local-model defaults are kept **verbatim** in all three (`http://127.0.0.1:11434`,
`qwen2.5-coder:7b`, `qwen2.5-coder:1.5b`), so a daemon started from the TypeScript workspace is
found by the Python and PHP consoles. The substantive divergence is that the TypeScript *renders*
already-resolved settings while both ports actually *check* — the shell half of the original
(`check-prereqs.sh`) has nowhere else to go once the monorepo is gone.
