# Examples

Companion code for **Agentic AI Architectures: Multi-Agent System Patterns
with TypeScript** (Besleaga, 2026) — PHP replica.

Each subdirectory is keyed to a book chapter, mirroring the directory names
of the [TypeScript original](https://github.com/andreibesleaga/agentic-ai-architectures/tree/main/examples)
exactly. Each runnable example is self-contained under the shared root
`composer.json` / `phpunit.xml`, with its own `README.md`, `.env.example`,
`src/`, and `tests/`.

## Chapter index

| Directory | Chapter | Status | Offline run recipe |
|-----------|---------|--------|---------------------|
| [`ch01-landscape/`](ch01-landscape/) | 1 | scaffold — implementation pending (3 sub-projects) | `vendor/bin/phpunit --testsuite ch01` (customer-support: nested Laravel app — `php artisan test` inside its dir) |
| [`ch02-environment/`](ch02-environment/) | 2 | scaffold — implementation pending | `vendor/bin/phpunit --testsuite ch02` |
| [`ch03-agentic-patterns/`](ch03-agentic-patterns/) | 3 | theory only (adaptation pointer) | `vendor/bin/phpunit --testsuite ch03` |
| [`ch04-agentic-shift/`](ch04-agentic-shift/) | 4 | scaffold — implementation pending | `vendor/bin/phpunit --testsuite ch04` |
| [`ch05-agentic-data/`](ch05-agentic-data/) | 5 | scaffold — implementation pending | `vendor/bin/phpunit --testsuite ch05` |
| [`ch06-memory-patterns/`](ch06-memory-patterns/) | 6 | scaffold — implementation pending | `vendor/bin/phpunit --testsuite ch06` |
| [`ch07-reasoning-decision-patterns/`](ch07-reasoning-decision-patterns/) | 7 | scaffold — implementation pending | `vendor/bin/phpunit --testsuite ch07` |
| [`ch08-kanban-pattern/`](ch08-kanban-pattern/) | 8 | scaffold — implementation pending | `vendor/bin/phpunit --testsuite ch08` |
| [`ch09-distributed-actor-model/`](ch09-distributed-actor-model/) | 9 | excluded (README only) | `vendor/bin/phpunit --testsuite ch09` |
| [`ch10-team-archetypes/`](ch10-team-archetypes/) | 10 | theory only (adaptation pointer) | `vendor/bin/phpunit --testsuite ch10` |
| [`ch11-a2a-protocol/`](ch11-a2a-protocol/) | 11 | scaffold — implementation pending | `vendor/bin/phpunit --testsuite ch11` |
| [`ch12-mcp-protocol/`](ch12-mcp-protocol/) | 12 | scaffold — implementation pending | `vendor/bin/phpunit --testsuite ch12` |
| [`ch13-advanced-agentic/`](ch13-advanced-agentic/) | 13 | scaffold — implementation pending | `vendor/bin/phpunit --testsuite ch13` |
| [`ch14-observability-testing-economics/`](ch14-observability-testing-economics/) | 14 | scaffold — implementation pending | `vendor/bin/phpunit --testsuite ch14` |
| [`ch15-governance/`](ch15-governance/) | 15 | scaffold — implementation pending | `vendor/bin/phpunit --testsuite ch15` |
| [`ch16-future-scalable-evolving/`](ch16-future-scalable-evolving/) | 16 | scaffold — implementation pending | `vendor/bin/phpunit --testsuite ch16` |
| [`ch17-ethics-alignment-sustainability/`](ch17-ethics-alignment-sustainability/) | 17 | scaffold — implementation pending (theory README + runnable AgenticMedicalImagingHelper) | `vendor/bin/phpunit --testsuite ch17` |

Every row's run recipe is **offline** — keyless, deterministic, CI-safe. Each
example's own README additionally documents a **live** recipe once its
implementation lands.

## Conventions

- Every example folder has its own `README.md` with what it demonstrates,
  how to run it offline and live, and how to test it.
- Theory chapters (3, 10) carry a short adaptation pointer back to the
  TypeScript pattern-dictionary README rather than duplicating it.
- Tests live under each example's `tests/` directory, collected by the root
  `phpunit.xml` into one `<testsuite>` per chapter.
- Cross-chapter composition is shown by vendoring — e.g. Ch 7 will copy the
  Ch 6 experience-buffer code into its own `src/Buffer.php`, matching the
  TypeScript repo's `ch07-reasoning-decision-patterns/validation-reasoning-loop/src/buffer.ts`
  vendoring of `ch06-memory-patterns/experience-buffer/src/buffer.ts`.

## Status

This is the scaffold — see the root [`README.md`](../README.md) Status
section and [`PYTHON-PHP-REPLICATION-PLAN.md`](../../PYTHON-PHP-REPLICATION-PLAN.md)
for the phased implementation plan.

## License

MIT — see [LICENSE](../LICENSE).
