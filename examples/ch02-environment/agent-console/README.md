# agent-console (Chapter 2 — Setting Up the Practitioner's Environment)

PHP port of the TypeScript original at
[`agentic-ai-architectures/examples/ch02-environment/apps/agent-console`](https://github.com/andreibesleaga/agentic-ai-architectures/tree/main/examples/ch02-environment).

Stack: **PHP standard library only** — no dependencies beyond the Composer autoloader.

## Product design

See [`docs/PRODUCT.md`](./docs/PRODUCT.md) for the unified PRD / SPEC / user stories / architecture.

## What it demonstrates

An environment-readiness CLI. Running it prints a report with, in order:

1. **`php-version`** — is the interpreter at or above the 8.3 floor this repository's `composer.json` requires?
2. **`composer`** — is Composer on `PATH`?
3. **`php-extensions`** — are `json`, `mbstring` and `curl` compiled in? (The two failures that actually
   bite PHP readers are an old interpreter and a missing extension, and both surface as a confusing
   error several chapters later rather than at the point of failure.)
4. **Config env vars** (`OLLAMA_HOST`, `DEFAULT_CHAT_MODEL`, `DEFAULT_AUTOCOMPLETE_MODEL`) — each has a
   sane default mirroring the TypeScript workspace's local-model settings, so these are always `OK`;
   the detail shows whether the machine overrode the default.
5. **Optional secrets** (`OPENAI_API_KEY`, `OPENROUTER_API_KEY`) — presence is reported, the value is
   **never** echoed. `MISSING` is expected and non-fatal on a keyless machine.
6. **`ollama-connectivity`** — a 0.5 s probe against a local Ollama daemon's `/api/tags`.
   `UNREACHABLE` never fails the report.

The report **always exits 0**. It is a diagnostic, not a gate: every example in this repository
already has a deterministic offline fallback, so nothing here needs to block a reader who has not
installed Ollama or set an API key.

The teaching point is smaller than the file count suggests: **everything the report is built from is
injected** — the environment array, the interpreter facts (`Runtime`), the `which`-style lookup
(`BinaryLocator`) and the connectivity probe (`ConnectivityProbe`). `bin/main.php` is the only file
that touches the real machine. That is what makes the whole suite deterministic on any laptop and in
CI, and it is the same seam discipline every later chapter applies to LLM calls.

## Module layout

```
src/
├── Status.php             # backed enum: OK / MISSING / TOO OLD / UNREACHABLE / SKIPPED
├── CheckResult.php        # one report line
├── Runtime.php            # interpreter version + loaded extensions, as injected data
├── LocalModels.php        # resolved Ollama host + model tiers, and the documented defaults
├── ToolchainChecks.php    # the machine questions: php-version, composer, php-extensions
├── EnvironmentChecker.php # the configuration questions + report assembly
├── EnvironmentReport.php  # the finished value object
├── ReportRenderer.php     # the aligned text output
├── BinaryLocator.php      # seam: `which`-style lookup
├── PathBinaryLocator.php  #   ... real implementation, walks PATH itself
├── ConnectivityProbe.php  # seam: reachability
└── OllamaProbe.php        #   ... real implementation, GET /api/tags with a 0.5 s timeout
bin/
└── main.php               # the only file that reads the real machine
tests/
├── Support/               # injected test doubles + the shared wiring harness
├── Unit/                  # ToolchainChecks, EnvironmentChecker, the connectivity check, the renderer
├── Integration/           # the real PATH locator and the real probe, against loopback only
└── E2E/                   # bin/main.php as a process, plus the probe against a live local server
```

## Run offline

```bash
# from the repo root
php examples/ch02-environment/agent-console/bin/main.php
```

No environment variables and no network access are required — this is the default. It prints the
report and exits `0` even with everything missing:

```
Chapter 2 Practitioner Environment (PHP)

php-version                 OK          8.3.29
composer                    OK          /usr/local/bin/composer
php-extensions              OK          json, mbstring, curl
OLLAMA_HOST                 OK          not set, using default: http://127.0.0.1:11434
DEFAULT_CHAT_MODEL          OK          not set, using default: qwen2.5-coder:7b
DEFAULT_AUTOCOMPLETE_MODEL  OK          not set, using default: qwen2.5-coder:1.5b
OPENAI_API_KEY              MISSING     not set - optional, offline fallback used
OPENROUTER_API_KEY          MISSING     not set - optional, offline fallback used
ollama-connectivity         UNREACHABLE http://127.0.0.1:11434

Ollama host: http://127.0.0.1:11434
Chat model: qwen2.5-coder:7b
Autocomplete model: qwen2.5-coder:1.5b
Next steps:
  1. Run composer install, then php vendor/bin/phpunit before editing later chapter examples.
  2. Start Ollama locally (native install, or docker compose up -d ollama in the TypeScript workspace) for a local-first model loop.
  3. Set OPENAI_API_KEY or OPENROUTER_API_KEY only if you want a hosted-model fallback.
```

## Run live (env vars)

Nothing here calls a hosted LLM, so "live" only changes what the report *shows* — set real values to
see `OK` instead of `MISSING` / `UNREACHABLE`:

```bash
cp examples/ch02-environment/agent-console/.env.example \
   examples/ch02-environment/agent-console/.env
$EDITOR examples/ch02-environment/agent-console/.env

export $(grep -v '^#' examples/ch02-environment/agent-console/.env | xargs)
php examples/ch02-environment/agent-console/bin/main.php
```

To see `ollama-connectivity` report `OK`, start Ollama first (a native install, or the TypeScript
workspace's `docker compose up -d ollama`) and rerun.

## Test

```bash
# from the repo root
php vendor/bin/phpunit --testsuite ch02
```

36 tests, fully offline and keyless. Every check takes its environment, interpreter facts, binary
lookup and connectivity probe as injected collaborators, so the suite never depends on what is
installed on the machine running it and never opens an outbound socket. The two tiers that do use
real I/O stay on loopback: `tests/Integration/PathBinaryLocatorTest.php` builds its own temporary
directory, and `tests/E2E/AgentConsoleTest.php` starts a throwaway `php -S` server on an **ephemeral
port** and **polls it for readiness** rather than sleeping.

There is no `@group live` test here: nothing in this example can be run "live".

## Environment variables

| Variable | Required | Effect when unset |
| -------- | :------: | ----------------- |
| `OLLAMA_HOST` | No | Defaults to `http://127.0.0.1:11434` (also the probe target) |
| `DEFAULT_CHAT_MODEL` | No | Defaults to `qwen2.5-coder:7b` |
| `DEFAULT_AUTOCOMPLETE_MODEL` | No | Defaults to `qwen2.5-coder:1.5b` |
| `OPENAI_API_KEY` | No | Reported `MISSING`; never called or echoed by this example |
| `OPENROUTER_API_KEY` | No | Reported `MISSING`; never called or echoed by this example |

## Simplifications vs the TypeScript version

- **The whole pnpm + Turborepo monorepo collapses to one CLI.** The TypeScript original is a
  workspace (`package.json` + `pnpm-workspace.yaml` + `turbo.json`) with a `.devcontainer/`,
  `docker-compose.yml` (Ollama), `.continue/config.yaml`, `agents/AGENTS.md` and
  `scripts/{bootstrap,check-prereqs,pull-models}.sh`. This repository already gives PHP readers the
  workspace/task-graph story from its root `composer.json` scripts, so none of that machinery is
  reproduced per example — only the one thing a reader actually *runs*, the `apps/agent-console`
  smoke app, is ported.
- **`scripts/check-prereqs.sh`'s shell checks become first-class PHP checks.** The TypeScript splits
  "is this machine ready" (shell: Node major version, `pnpm --version`, `docker info`) from
  "render the resolved settings" (`environment-report.ts`, which checks nothing). This port has no
  workspace to shell out to, so both halves live in `ToolchainChecks` + `EnvironmentChecker` — and
  the Node/pnpm questions become the PHP ones: interpreter floor, Composer, required extensions.
- **`environment-report.ts`'s `packageManager` and `workspaceLayout` fields are dropped.** There is
  no `pnpm-workspace.yaml` analogue per example. In their place this port adds the *checks* the
  TypeScript version never had — it only rendered already-resolved values.
- **The connectivity probe is new relative to `environment-report.ts`**, which made no network call.
  It makes explicit what `scripts/pull-models.sh` silently assumes (a daemon answering on `:11434`),
  and it is injectable, short-timeout, and never fatal.
- **No Dev Container, Continue config or Docker Compose Ollama service is reproduced.** They are
  language-neutral and fully documented in the TypeScript original; a PHP reader who wants the same
  reproducible editor or containerised Ollama uses those files directly. That is exactly why this
  port keeps the TypeScript's model names (`qwen2.5-coder:7b` / `qwen2.5-coder:1.5b`) and port
  (`11434`) **verbatim** — start Ollama there, and this console finds it here.
- **`agents/AGENTS.md`** has no chapter-specific PHP analogue; this repository's root conventions
  play that role at the whole-repo level.
- **No Ollama client package.** The natural choice for a PHP reader building a real Ollama
  integration is [`ArdaGnsrn/ollama-php`](https://github.com/ArdaGnsrn/ollama-php) (listed in
  [`awesome-ai-php`](https://github.com/andreibesleaga/awesome-ai-php)), and that is what to reach
  for when you want the *API*. This example only asks whether a daemon is answering an
  unauthenticated `GET /api/tags`, which is twelve lines of PHP stream wrappers — twelve lines is
  the right size for a liveness check, and adding a dependency to this particular example would
  contradict the point of a stdlib-only environment check.

## Production notes

How this would change at scale, without changing what the example teaches:

- **Exit codes would become meaningful.** A CI preflight wants `TOO OLD` and a missing extension to
  fail the build while a missing optional key does not. That is a policy object mapping
  `Status` → severity → exit code, injected into `bin/main.php`. It is deliberately absent here
  because the moment the console can fail, readers start debugging the console instead of the
  chapter.
- **Machine-readable output.** A `--format=json` flag rendering `EnvironmentReport` for a dashboard
  is a second `ReportRenderer` implementation and nothing else — the report is already a pure value
  object, which is the point of keeping rendering separate from checking.
- **Probe budget.** One probe at 0.5 s is fine. A dozen service probes would want to run
  concurrently under a total wall-clock budget; in PHP that means `curl_multi`, which is real
  complexity this chapter is not about.
- **Secret handling.** Reporting presence without the value is the whole discipline here. At scale
  you would also want provenance ("from `.env`", "from the vault agent") — but never the value, and
  never a prefix of it.

## License

MIT — see [LICENSE](../../../LICENSE).
