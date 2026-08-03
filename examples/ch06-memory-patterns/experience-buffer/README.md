# experience-buffer (Chapter 6 §6.7 — Perception and Cognitive Memory Patterns)

PHP port of the TypeScript original at
[`agentic-ai-architectures/examples/ch06-memory-patterns/experience-buffer`](https://github.com/andreibesleaga/agentic-ai-architectures/tree/main/examples/ch06-memory-patterns/experience-buffer).

A tiny prioritised **Experience Buffer**: a **SumTree** for O(log N) priority-weighted sampling,
validated records, and a JSON file so an agent's reflections survive a process restart.
**Zero dependencies** — only the Composer autoloader.

## Product design

See [`docs/PRODUCT.md`](./docs/PRODUCT.md) for the unified PRD / SPEC / user stories / architecture.

## What it demonstrates

Four memory primitives in one small module:

| Primitive | Where to find it |
| --------- | ---------------- |
| **Validated episodic record** | `Experience` + `ExperienceValidator` |
| **SumTree for O(log N) sampling** | `SumTree::sample()` |
| **Prioritised replay** | `ExperienceBuffer::sample($count)` |
| **Reflection persistence** | `ExperienceBuffer::add()` → `persist()` |
| **Top-k eviction** | `ExperienceBuffer::lowestPriorityIndex()` |

This is an **algorithm, not a domain**. There is deliberately no repository, no aggregate root and
no domain event here: dressing a SumTree up as tactical DDD would teach the wrong lesson about when
DDD pays. (Chapters 1, 15 and 17 are where this repository does apply it, because those examples
have a real bounded context.)

## Module layout

```
src/
├── Experience.php                  # the typed record (8 fields, the §6.7 schema)
├── ExperienceValidator.php         # the boundary: untrusted array -> Experience, or throw
├── Outcome.php                     # backed enum: success | failure
├── SumTree.php                     # O(log N) priority-weighted sampling
├── ExperienceBuffer.php            # replay + eviction + JSON persistence
├── Randomizer.php                  # seam: the sampling draw
├── NativeRandomizer.php            #   ... \Random\Randomizer, seeded or CSPRNG
├── ExperienceBufferException.php   # per-example exception marker interface
├── InvalidExperienceException.php  # malformed record (thrown at add() and at load)
└── CorruptBufferFileException.php  # the file is not a JSON array of slots
bin/
└── main.php                        # CLI demo: 10 experiences in, 1000-trial sampling out
tests/
├── Support/                        # TempDir + SequenceRandomizer (randomness as a script)
├── Unit/                           # SumTree, Experience, ExperienceValidator — pure, no I/O
├── Integration/                    # the buffer itself: the buffer.test.ts port + format + recovery
└── E2E/                            # bin/main.php as a process
```

## Run offline

```bash
# from the repo root
php examples/ch06-memory-patterns/experience-buffer/bin/main.php
```

Exits `0`. There is no other mode — no key, no network, no configuration. The output is
deterministic (the demo seeds its randomiser and uses a fixed timestamp base):

```
Experience Buffer demo — capacity 10, persisting to /tmp/ch06-buffer-.../buffer.json

Stored 10 experiences.

Sampling 3 records x 1000 trials. Selection counts (top 5 by frequency):
  failure  priority=1.00  selected=465x (step 8: rejected, retry next time)
  failure  priority=1.00  selected=453x (step 2: rejected, retry next time)
  failure  priority=1.00  selected=453x (step 5: rejected, retry next time)
  failure  priority=1.00  selected=437x (step 1: rejected, retry next time)
  failure  priority=1.00  selected=429x (step 4: rejected, retry next time)

Observation: failures (priority 1.0) are replayed ~5x more often than successes (priority 0.2).
```

## Run live (env vars)

There is nothing live to run. This example makes no LLM call, no network call, and reads no
environment variable — see [`.env.example`](./.env.example). It is keyless *by construction*, not by
fallback.

## Test

```bash
# from the repo root
php vendor/bin/phpunit --testsuite ch06
```

53 tests, keyless, offline, deterministic. There is no `@group live` test: nothing here can be run
live.

The tiering is honest rather than flattering: `SumTree`, `Experience` and `ExperienceValidator` are
pure and sit in **Unit/**, while every test of `ExperienceBuffer` itself sits in **Integration/**,
because each `add()` really does rewrite a file. Every artifact is written to a temporary directory,
never the repository tree.

### Acceptance criteria (Table 6-4)

| # | Criterion | How it's verified |
| - | --------- | ----------------- |
| (a) | `sample` in O(log N); `add` / `updatePriority` are O(N) bounded by capacity | `testAAddSampleAndUpdatePriority...`: 1024 adds + 8192 samples inside a generous ceiling |
| (b) | High-priority surfaced more than uniform | `testBHighPriorityEntriesAreSampledMoreOften...`: priority-1.0 entries selected far more than priority-0.1 |
| (c) | Reflections persist across restarts | `testCReflectionsPersistAcrossAFreshProcess`: write, then a new `ExperienceBuffer` reloads the same reflection |
| (d) | Eviction preserves top-k | `testDAtCapacityEvictionPreservesTheTopK...`: the lowest-priority entry is always the one evicted |

## How Chapter 7 uses this

The Chapter 7 [`validation-reasoning-loop`](../../ch07-reasoning-decision-patterns/validation-reasoning-loop/)
**vendors a copy of this example's `src/`** — a deliberate copy, not an import across examples and
not a Composer path repository, so each example stays self-contained and runnable on its own. That
is exactly what the TypeScript companion does with `buffer.ts`.

Each vendored file is **identical to its original apart from the `namespace` line**, which PSR-4
forces to differ. Verify it:

```bash
# from the repo root — prints nothing when the copies are in sync
for f in $(ls examples/ch06-memory-patterns/experience-buffer/src); do
  diff -I '^namespace ' \
    "examples/ch06-memory-patterns/experience-buffer/src/$f" \
    "examples/ch07-reasoning-decision-patterns/validation-reasoning-loop/src/$f"
done
```

**If you edit one copy, re-copy it to the other.** `rector.php` already skips ch07's
`ExperienceBuffer.php` precisely so an automated modernisation cannot quietly break that equality.

## Simplifications vs the TypeScript version

- **Validation: a hand-written validator instead of Zod.** `ExperienceSchema.parse(e)` becomes
  `ExperienceValidator::validate($record)` — same "parse at the boundary, throw on a malformed
  record" contract, same field set, same `priority >= 0` and `outcome ∈ {success, failure}` rules.
  PHP has no Zod and none of the candidates is worth a dependency for eight fields. This turns out
  to be the honest version of the lesson rather than a downgrade: every rule Zod states
  declaratively is visible as a condition, and the test suite exercises each one instead of
  trusting a library.
- **`add()` accepts a raw array as well as an `Experience`.** In TypeScript the record is an object
  literal that only becomes validated inside `add()`. A PHP `Experience` is already type-safe once
  constructed, so `add()` takes `Experience|array` in order to preserve the behaviour the TypeScript
  test exercises: *a malformed record reaches `add()` and is rejected there.*
- **Injected randomiser.** The TypeScript calls `Math.random()` directly inside `sample()`; the
  house determinism rule forbids bare randomness in logic, so the draw comes from a `Randomizer`.
  Beyond determinism this buys precision: `tests/Support/SequenceRandomizer` scripts the draws, so
  this port can assert *which slots* a sample returns, where the TypeScript suite can only assert a
  ratio.
- **`sample($count)` also guards `$count <= 0`.** TypeScript's `total / 0` is `Infinity` and
  harmlessly skips the loop; PHP raises `DivisionByZeroError`. One extra condition, no behaviour
  change for `$count >= 1`.
- **Eleven small files where TypeScript has one.** PSR-4 is one class per file, and the enum,
  validator, randomiser seam and three exception types each earn their own. The
  `Experience`/`SumTree`/`ExperienceBuffer` trio a reader is following from the book is unchanged.
- **Typed exceptions instead of whatever `JSON.parse` throws.** `InvalidExperienceException` and
  `CorruptBufferFileException` both implement the `ExperienceBufferException` marker interface, so a
  caller can catch this example and nothing else. The TypeScript version leaves the corrupt-file
  case entirely to the runtime.
- **`updatePriority` returns a new record rather than spreading over the old one.** `Experience` is
  `final readonly`, so `{ ...items[slot]!, priority }` becomes `withPriority()`. Same result, and
  nothing else in the buffer can mutate a stored record.
- **Timestamps are supplied by the caller, and the demo uses a fixed base.** `ts` is a field on the
  record, never read from a clock inside the buffer. `bin/main.php` uses a constant epoch base and a
  seeded randomiser, so the demo prints identical numbers on every run — the TypeScript demo uses
  `Date.now()` and `Math.random()` and drifts run to run. (`tests/E2E/DemoTest.php` asserts that two
  separate processes produce byte-identical output.)
- **On-disk JSON format is unchanged**, and this is asserted rather than assumed: an array of
  `capacity` slots with `null` holes, two-space indent, `reflection` omitted entirely when absent,
  fields in the TypeScript order, `/` and non-ASCII unescaped. PHP's `JSON_PRETTY_PRINT` indents
  with four spaces, so `ExperienceBuffer::encode()` halves the leading indent to match
  `JSON.stringify(items, null, 2)`. A `buffer.json` written by any of the three versions is readable
  by the other two.

## Production notes

How this would change at scale, without changing what the example teaches:

- **Persistence would stop being "rewrite the whole file on every mutation."** That is O(n) per
  `add()` and, across a full buffer, quadratic — visible in test (a), where 1024 adds cost seconds
  while all 8192 samples cost milliseconds. A real buffer writes an append-only log and snapshots
  periodically, or keeps the records in SQLite and the tree in memory. The naive version is kept
  here because it makes the durability property obvious in six lines.
- **Concurrent writers would need a lock.** Two processes sharing one `buffer.json` will lose
  writes. `flock()` around the read-modify-write, or a single owning process, is the fix; it is
  absent here because introducing it would bury the SumTree under file-locking code.
- **Priorities would decay.** Prioritised replay in the literature anneals its exponent and often
  applies importance-sampling weights; §6.7's version is the unweighted core so the mechanism is
  visible.
- **Eviction would be O(log N) too.** `lowestPriorityIndex()` is a linear scan — fine at capacity
  1024, wrong at 10⁶, where you would keep a min-heap alongside the tree.

## Environment variables

None. This example makes no external call and reads no environment variable.

## License

MIT — see [LICENSE](../../../LICENSE).
