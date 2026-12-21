# Examples

Companion code for **Agentic AI Architectures: Multi-Agent System Patterns
with TypeScript** (Besleaga, First Edition) — PHP replica.

Each subdirectory is keyed to a book chapter, mirroring the directory names
of the [TypeScript original](https://github.com/andreibesleaga/agentic-ai-architectures/tree/main/examples)
exactly. Each runnable example is self-contained under the shared root
`composer.json` / `phpunit.xml`, with its own `README.md`, `.env.example`,
`src/`, and `tests/` — except `ch01-landscape/customer-support`, a nested
Laravel app with its own `composer.json`, `phpunit.xml` and `app/`.

## Chapter index

| Directory | Chapter | Status | Offline run recipe |
|-----------|---------|--------|---------------------|
| [`ch01-landscape/`](ch01-landscape/) | 1 | implemented: `eco-pharma-redesigner`, `enterprise-risk-auditor`, `customer-support` | `vendor/bin/phpunit --testsuite ch01` (customer-support: nested Laravel app — `php artisan test` inside its dir) |
| [`ch02-environment/`](ch02-environment/) | 2 | implemented: `agent-console` | `vendor/bin/phpunit --testsuite ch02` |
| [`ch03-agentic-patterns/`](ch03-agentic-patterns/) | 3 | implemented: `patterns-sampler` | `vendor/bin/phpunit --testsuite ch03` |
| [`ch04-agentic-shift/`](ch04-agentic-shift/) | 4 | implemented: `research-loop` | `vendor/bin/phpunit --testsuite ch04` |
| [`ch05-agentic-data/`](ch05-agentic-data/) | 5 | implemented: `memory-data` | `vendor/bin/phpunit --testsuite ch05` |
| [`ch06-memory-patterns/`](ch06-memory-patterns/) | 6 | implemented: `experience-buffer` | `vendor/bin/phpunit --testsuite ch06` |
| [`ch07-reasoning-decision-patterns/`](ch07-reasoning-decision-patterns/) | 7 | implemented: `validation-reasoning-loop` | `vendor/bin/phpunit --testsuite ch07` |
| [`ch08-kanban-pattern/`](ch08-kanban-pattern/) | 8 | implemented: `multi-agent-etl` | `vendor/bin/phpunit --testsuite ch08` |
| [`ch09-distributed-actor-model/`](ch09-distributed-actor-model/) | 9 | excluded (README only) | — (no code, no test suite) |
| [`ch10-team-archetypes/`](ch10-team-archetypes/) | 10 | implemented: `archetype-arena` | `vendor/bin/phpunit --testsuite ch10` |
| [`ch11-a2a-protocol/`](ch11-a2a-protocol/) | 11 | implemented: `concierge-vendor` | `vendor/bin/phpunit --testsuite ch11` |
| [`ch12-mcp-protocol/`](ch12-mcp-protocol/) | 12 | implemented: `enterprise-telemetry` | `vendor/bin/phpunit --testsuite ch12` |
| [`ch13-advanced-agentic/`](ch13-advanced-agentic/) | 13 | implemented: `personal-agent` | `vendor/bin/phpunit --testsuite ch13` |
| [`ch14-observability-testing-economics/`](ch14-observability-testing-economics/) | 14 | implemented: `observable-agent` | `vendor/bin/phpunit --testsuite ch14` |
| [`ch15-governance/`](ch15-governance/) | 15 | implemented: `compliance-proxy` | `vendor/bin/phpunit --testsuite ch15` |
| [`ch16-future-scalable-evolving/`](ch16-future-scalable-evolving/) | 16 | implemented: `hybrid-agent` | `vendor/bin/phpunit --testsuite ch16` |
| [`ch17-ethics-alignment-sustainability/`](ch17-ethics-alignment-sustainability/) | 17 | implemented: `AgenticMedicalImagingHelper` | `vendor/bin/phpunit --testsuite ch17` |

Every row's run recipe is **offline** — keyless, deterministic, CI-safe. Each
example's own README additionally documents a **live** recipe.

## Conventions

- Every example folder has its own `README.md` with what it demonstrates,
  how to run it offline and live, and how to test it.
- `ch03-agentic-patterns` and `ch10-team-archetypes` each ship a runnable
  sampler, and their chapter README points back to the TypeScript
  pattern-dictionary README rather than duplicating it.
- Tests live under each example's `tests/` directory, collected by the root
  `phpunit.xml` into one `<testsuite>` per chapter.
- Cross-chapter composition is shown by vendoring — e.g.
  `ch07-reasoning-decision-patterns/validation-reasoning-loop/src/` carries a
  copy of the ten files of `ch06-memory-patterns/experience-buffer/src/`,
  matching the TypeScript repo's `ch07-reasoning-decision-patterns/validation-reasoning-loop/src/buffer.ts`
  vendoring of `ch06-memory-patterns/experience-buffer/src/buffer.ts`.

## Status

Implemented — see the root [`README.md`](../README.md) Status section.
Ported chapter by chapter from the TypeScript companion repo.

## License

MIT — see [LICENSE](../LICENSE).
