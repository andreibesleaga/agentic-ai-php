# Chapter 6 — Perception and Cognitive Memory Patterns

*Short orientation for the PHP port. Summarised in this repository's own words.*

## The core idea

An agent that forgets its failures repeats them. The chapter's memory primitive is a **prioritised
experience buffer**: episodes are stored with a priority, and replay is biased toward the
high-priority ones — which in practice means failures get revisited far more often than successes.
A **SumTree** makes that draw O(log N) instead of O(N), and a JSON file makes it survive a restart.

## How it applies to this chapter's example

`experience-buffer/` is the buffer and nothing else. `src/SumTree.php` is the sampling structure,
`src/ExperienceBuffer.php` adds replay, top-k eviction and persistence, `src/Experience.php` +
`src/ExperienceValidator.php` are the validated record and its boundary, and `src/Randomizer.php`
is the injected draw. `bin/main.php` stores ten experiences and samples 1000 times to show the
~5x replay bias falling out of the priorities.

**The SumTree is hand-written in all three languages on purpose.** A library would hide the one
data structure the chapter exists to explain; implementing it *is* the lesson. Chapter 7 vendors a
copy of this whole module rather than importing it, so each example stays self-contained.

## The three ports side by side

| | TypeScript (original) | Python | PHP (this repo) |
| --- | --- | --- | --- |
| SumTree | hand-written, `src/buffer.ts` | hand-written, `src/buffer.py` | hand-written, `src/SumTree.php` |
| Record validation | `zod` `ExperienceSchema` | `pydantic` `Experience(BaseModel)` | hand-written `ExperienceValidator` |
| Dependencies | `zod` | `pydantic` (a repo-root dep) | **none** — the autoloader only |
| Randomness | `Math.random()` inline in `sample()` | injectable `random.Random` | injected `Randomizer`; tests script the draws with `SequenceRandomizer` |
| Layout | one file | one file | eleven files (PSR-4: one class each) |
| Failure types | whatever the runtime throws | `pydantic.ValidationError` | `InvalidExperienceException` / `CorruptBufferFileException` behind one marker interface |
| Mutation | spread over the stored record | in place | `Experience` is `final readonly`; `withPriority()` returns a new record |
| Empty-buffer guard | `sample()` returns `-1` | identical | identical |

The on-disk JSON format is the same in all three — an array of `capacity` slots with `null` holes,
two-space indent, `reflection` omitted when absent, fields in the TypeScript order — so a
`buffer.json` written by any port is readable by the other two. The PHP port asserts that rather
than assuming it, because `JSON_PRETTY_PRINT` indents with four spaces and has to be corrected.
