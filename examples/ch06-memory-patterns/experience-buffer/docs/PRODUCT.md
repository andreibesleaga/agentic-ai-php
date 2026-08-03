# experience-buffer (PHP, Chapter 6 §6.7 — Perception and Cognitive Memory Patterns) — Product Design

> Companion document for **Chapter 6 §6.7** of *Agentic AI Architectures: Multi-Agent System Patterns with TypeScript*, PHP port. Ported from the TypeScript original's [`docs/PRODUCT.md`](https://github.com/andreibesleaga/agentic-ai-architectures/tree/main/examples/ch06-memory-patterns/experience-buffer/docs/PRODUCT.md).

## 1. Summary

A prioritised **Experience Buffer**: an agent's episodic memory with a replay policy. Records go in, a **SumTree** makes priority-weighted sampling O(log N), a JSON file makes the memories outlive the process, and eviction at capacity always drops the weakest memory rather than the oldest.

The teaching point is density: four memory primitives — episodic capture, prioritised replay, reflection augmentation, durable persistence — fit in one small module with **zero dependencies**.

## 2. PRD — Product Requirements

- **Audience.** A reader of Chapter 6 who wants prioritised replay to stop being a diagram, and a developer who wants a copy-pasteable buffer.
- **Problem.** An agent that samples its history uniformly spends most of its learning budget re-reading the episodes it already handles well. The interesting episodes — the failures and the surprises — are exactly the rare ones.
- **Goals.** (a) sampling probability proportional to priority, in O(log N); (b) reflections that survive a restart; (c) eviction that preserves the top-k; (d) malformed records rejected at the boundary, never stored; (e) fully deterministic under test.
- **Non-goals.** A vector store, a database, importance-sampling weights, priority annealing, multi-process safety, or any LLM call. Also: tactical DDD — this is an algorithm, and saying so is part of the lesson.
- **Acceptance criteria (Table 6-4).** (a) `sample` in O(log N), `add`/`updatePriority` O(N) bounded by capacity; (b) high-reward and high-error events surface more often than uniform sampling; (c) reflections persist across process restarts; (d) eviction preserves the top-k priority entries at capacity.

## 3. SPEC — Functional & Non-Functional

**Functional**

- `src/Experience.php` — the typed 8-field record (`id`, `state`, `action`, `reward`, `outcome`, `reflection?`, `priority`, `ts`), immutable, with `withPriority()` and the on-disk `toArray()`.
- `src/Outcome.php` — `success | failure` as a backed enum.
- `src/ExperienceValidator.php` — the boundary: an untrusted array becomes an `Experience` or a typed exception. The PHP stand-in for the original's Zod schema.
- `src/SumTree.php` — `update()`, `total()`, `sample()`; `2 * capacity - 1` nodes, leaves last, including the §6.7 empty-buffer guard.
- `src/ExperienceBuffer.php` — `add()`, `sample()`, `updatePriority()`, `size()`, `list()`, plus persistence and eviction.
- `src/Randomizer.php` / `src/NativeRandomizer.php` — the injected sampling draw.
- `src/*Exception.php` — a marker interface plus the two concrete failures (malformed record, corrupt file).
- `bin/main.php` — the demo: 10 mixed-priority experiences in, a 1000-trial sampling table out.

**Non-functional**

- PHP 8.3+, zero dependencies beyond the Composer autoloader.
- PHPStan level 9, PHPMD complexity ruleset, PSR-12 — all clean.
- Determinism: no wall clock anywhere in the buffer (`ts` is caller-supplied), and no bare randomness — the draw is a constructor argument. The demo and every test seed it.
- **The on-disk format is a cross-language contract.** A `buffer.json` written here must be readable by the TypeScript and Python versions, and vice versa; it is asserted in `tests/Integration/BufferPersistenceTest.php`, not assumed.

**Out-of-scope**

- Any network or model call; any concurrency control; any priority-annealing or importance-sampling refinement.

## 4. User Stories

1. *As a reader of Chapter 6, I want to see that high-priority experiences really are replayed more often, so that prioritised replay stops being an assertion in a diagram.*
   - Given `php examples/ch06-memory-patterns/experience-buffer/bin/main.php`, when it samples 3 records 1000 times, then the priority-1.0 failures dominate the frequency table over the priority-0.2 successes by roughly 5×.

2. *As an agent author, I want a reflection I wrote before a crash to still be there afterwards.*
   - Given a buffer that has written a reflection to its file, when a brand-new `ExperienceBuffer` is constructed over the same path, then `list()` returns the record with its reflection intact.

3. *As an agent author, I want a full buffer to forget the least useful memory, not the oldest one.*
   - Given a buffer at capacity, when a higher-priority record is added, then the lowest-priority record is the one evicted and every stronger record survives.

4. *As a developer, I want a malformed record rejected where it enters, not three chapters later.*
   - Given a record with `priority: -1` or `outcome: "weird"`, when `add()` is called, then `InvalidExperienceException` is thrown and the buffer is unchanged.

5. *As a test author, I want sampling assertions that are exact rather than statistical.*
   - Given a scripted `Randomizer`, when `sample(4)` runs over four equal-priority records, then the returned slots are exactly the ones the draws select — no tolerance, no flake.

## 5. Architecture

```
                     ┌──────────────────────┐
   raw array ───────▶│ ExperienceValidator  │──▶ Experience (typed, immutable)
   (caller or file)  └──────────────────────┘        │
                          throws on malformed        ▼
                                              ┌─────────────────┐
                                              │ ExperienceBuffer│
                                              └─────────────────┘
                                                │      │      │
                                    ┌───────────┘      │      └────────────┐
                                    ▼                  ▼                   ▼
                              SumTree            Randomizer          buffer.json
                       (O(log N) weighting)   (injected draw)   (slots + null holes)
```

Same shape as the TypeScript original — same SumTree, same buffer API, same file format. Only the validation half differs, because PHP has no Zod.

## 6. Implementation Map

| Chapter primitive (§6.7) | Implementation |
|---|---|
| `ExperienceSchema` | `Experience` + `ExperienceValidator` |
| `SumTree` (2·capacity−1 nodes, leaves last) | `SumTree` |
| Empty-buffer guard (`total() === 0 → -1`) | `SumTree::sample()` — as the printed listing specifies |
| Prioritised replay | `ExperienceBuffer::sample()` — stratified: one target per segment |
| Reflection augmentation | the optional `reflection` field, carried through `withPriority()` and `toArray()` |
| Durable persistence | `ExperienceBuffer::persist()` / `load()` |
| Top-k eviction | `ExperienceBuffer::lowestPriorityIndex()` |

## 7. Relationship to Chapter 7

Chapter 7's `validation-reasoning-loop` **vendors a copy of this `src/`** — identical apart from the `namespace` line PSR-4 forces to differ. It is a deliberate copy rather than a shared package, so each example stays self-contained, mirroring what the TypeScript companion does with `buffer.ts`. When the Chapter 7 loop's validator rejects a plan or a tool raises, the failure is written into this buffer with a verbalised reflection, so the next reasoning pass can learn from it. The README documents the diff command that verifies the copies are in sync.

## License

MIT — see [LICENSE](../../../../LICENSE).
