# Known differences from the TypeScript original

This repository is an **experimental PHP replica** of
[`agentic-ai-architectures`](https://github.com/andreibesleaga/agentic-ai-architectures), the
print-locked companion code for *Agentic AI Architectures: Multi-Agent System Patterns with
TypeScript* (Wiley, First Edition). The book's code is TypeScript; **that** repo is the print reference, not
this one. A Python replica exists too, and where the three differ it is noted here.

Every example ships its own *Simplifications vs the TypeScript version* section — read that first for
per-example detail. This file records the differences that apply repo-wide, plus the ones big enough
to be worth knowing before you compare a PHP file to its TypeScript sibling.

## Repo-wide differences

- **Keyless-offline is mandatory here.** Every example runs its full suite *and* its CLI entry point
  with no API keys set: each provider touchpoint falls back to deterministic output when no key is
  present, and to the *same* output when a key is present but the call fails. Several TypeScript
  examples simply exit with an error when a key is missing. Where that changed an exit code it is
  noted in the example's README.
- **Dependencies are pinned exactly**, like the TypeScript `package.json` files: every `require`
  and `require-dev` entry in both `composer.json` files names the version its `composer.lock`
  holds; only the PHP platform constraint stays a range (`^8.3`). Two pins also have a reason of
  their own: `mcp/sdk` (`0.10.0`) is pre-1.0 and renames things between releases, and
  `anthropic-ai/sdk` (`0.61.0`) stays below its 1.0.0 release of 2026-10-21, a major version not
  adopted yet. Composer's `validate --strict` warns about exact pins, so CI runs it with
  `--no-check-all`.
- **Frontends are not ported.** No Next.js, React or CopilotKit anywhere. Chapter 1's
  `customer-support` becomes a CLI-first Laravel app and `enterprise-risk-auditor` a sequential CLI
  pipeline; both keep the agent logic and drop the delivery stack.
- **PHPStan runs at level 9** across `examples/`, which forces every `mixed` from a wire or a file to
  be narrowed before it reaches domain logic. That is a teaching point in this repo, not merely a
  lint setting — it is why several ports have an explicit boundary-validation class the TypeScript
  original does not need.
- **Most examples have more tests than the TypeScript originals.** The surplus covers the
  offline-fallback machinery and the injected seams that make it testable. The exception is
  `customer-support`: 61 tests here against 69 unit tests plus Docker end-to-end tests in the
  TypeScript version.
- **One nested application.** `ch01-landscape/customer-support` is the only example with its own
  `composer.json`, `vendor/` and `artisan`; it is excluded from the root PSR-4 map, `phpunit.xml`,
  `phpstan.neon` and `rector.php`, and is tested with `php artisan test` in its own directory. CI has
  a dedicated job for it.

## Provider SDKs

Each provider is reached through a maintained PHP SDK — the official one where it exists:

| Provider | PHP client used | Status |
|---|---|---|
| Anthropic | `anthropic-ai/sdk` | **Official.** Matches TypeScript's `@anthropic-ai/sdk` and Python's `anthropic`. |
| OpenAI | `openai-php/client` | Community, but the de-facto standard and already the repo's dependency. |
| OpenRouter | `openai-php/client` with a custom base URI | OpenRouter is OpenAI-wire-compatible; Python does the same. |
| Google Gemini | `google-gemini-php/client` | **No *official* Google PHP SDK exists.** This is the maintained community client; further options are listed in [`awesome-ai-php`](https://github.com/andreibesleaga/awesome-ai-php). |
| OpenTelemetry | `open-telemetry/sdk` | Real OTel. The belief that it needs a PECL extension is false for manual spans plus a console exporter — the extension is only needed for *auto*-instrumentation. |

In every case the SDK sits behind a small per-example client **interface**. That interface is the
offline-fallback seam, not a mock of HTTP, which is why the whole suite runs keyless without opening
a socket.

⚠️ **Two traps worth knowing** if you extend these — both are why the fallback arms catch
`\Throwable` rather than a tidy provider-exception base class, and both are pinned by tests:

- **Anthropic** returns a `Generator` and throws a **`TypeError`** — not an `APIException` — when a
  200 response lacks `content-type: application/json`. A captive portal or gateway HTML page does
  exactly this.
- **Gemini** hydrates `finishReason` into a *closed* backed enum, so a value Google ships after the
  client's last release surfaces as a **`ValueError`**, which is an `\Error` and therefore not
  caught by `catch (\Exception)` at all.

In both cases the failure can also arrive *after* the call itself succeeded, during response
hydration — so response **extraction sits inside the `try`**, not after it. A fallback that only
wraps the call would let these escape.

## Libraries with no PHP equivalent

| TypeScript | PHP | Consequence |
|---|---|---|
| KaibanJS (Chapter 8) | `neuron-core/neuron-ai` Workflow | NeuronAI's `interrupt()` / `resume()` maps 1:1 onto KaibanJS' `BLOCKED → AWAITING_VALIDATION → validateTask(id)` cycle. NeuronAI has **no task-status concept**, so `TaskStatus`, `WorkflowStatus`, the `{taskResult:taskN}` interpolation and the ASCII board stay hand-written. Python instead re-implements a small kanban framework from scratch — a deliberate three-way split. |
| LangGraph.js (Chapter 17) | NeuronAI `Workflow` + `ParallelEvent` | Real fan-out/fan-in, sequential by default, which is what the chapter specifies. `symfony/workflow` was rejected: it is a state machine and its 8.x line requires PHP ≥ 8.4.1 against this repo's 8.3 floor. |
| Vercel AI SDK `generateObject` / `embed` | `openai-php/client` + typed validators | JSON-schema response format plus validation at the boundary. |
| `bun:sqlite` / `better-sqlite3` | PDO SQLite | No behavioural difference for these examples. |
| `sharp` | GD | Chapter 17 image resize/encode. |
| `grammy` (Telegram) | *dropped* | Chapter 13 is CLI-only. Python keeps Telegram behind an optional extra; PHP drops it outright. |
| `zod` / `valibot` | typed value objects + PHPStan 9 | An invalid input is made unrepresentable rather than merely rejected. |

## Deliberate divergences worth flagging

- **The vendored Chapter 6 buffer.** Chapter 7 vendors Chapter 6's `ExperienceBuffer` rather than
  depending on it, exactly as the TypeScript does. In TypeScript and Python the two copies are
  **byte-identical**; in PHP they differ by **exactly one line — the `namespace` declaration**, which
  PSR-4 requires to match the directory. That single-line divergence is unavoidable in PHP and is
  verified rather than assumed. `rector.php` skips the vendored copy so no automated rewrite can
  quietly break the equality.
- **Chapter 4 does not use the SDK's `toolRunner()`.** The official SDK ships a helper that runs the
  whole tool-use loop for you; using it would delete the one thing Chapter 4 exists to teach. The
  loop is driven by hand with `messages->create()`. This is the general rule the repo follows:
  prefer a maintained library — *unless* the library hides the mechanism the chapter is about.
- **Chapter 14 keeps the TypeScript's two-client split** (Anthropic for the verifier, OpenAI/
  OpenRouter for the loop). That is not redundancy: running the verifier on a different SDK *and*
  model family is what makes the chapter's Byzantine-fault argument.
- **The OpenRouter model defaults differ from the printed ones.** The book prints versioned ids
  (`google/gemini-2.5-flash`, `google/gemini-2.5-pro`, `anthropic/claude-haiku-4.5`,
  `openai/gpt-4o-mini`); OpenRouter retired some of them in December 2026, so the PHP examples default
  to its rolling aliases (`~google/gemini-flash-latest`, `~google/gemini-pro-latest`,
  `~anthropic/claude-haiku-latest`, `~openai/gpt-mini-latest`), which always point to the newest
  model of a family. Set the `OPENROUTER_MODEL*` variable to pin one.
- **Chapter 7's `LoopResult`** is an interface plus two classes, faithful to the TypeScript
  discriminated union. Python uses a single dataclass. All three are correct in their own language.
- **Per-example `Clock` interfaces rather than PSR-20 everywhere.** `psr/clock` returns a
  `DateTimeImmutable` and cannot express the monotonic millisecond durations several examples measure,
  so those define a small local `Clock` returning `float` milliseconds. Chapter 4, which only needs a
  timestamp, uses PSR-20 directly. This is a considered split, not drift.
- **Chapters 3 and 10 use no framework at all**, in all three languages, because a framework would
  hide the coordination logic those chapters exist to expose.
- **Chapter 16's `LocalSandbox` is intentionally unhardened**, exactly as in the TypeScript original —
  it is a teaching example of what *not* to ship. Do not copy it into anything real.
- **Chapter 15 hand-rolls its circuit breaker, PII detector and semantic firewall.** Those primitives
  *are* the chapter's lesson. (`symfony/rate-limiter` was also ruled out on the PHP 8.4.1 floor.)
- **Chapter 1's HTML→Markdown converter is hand-written.** **Python hand-rolls it too**, so adopting
  `league/html-to-markdown` would *create* a three-way asymmetry rather than remove one.
- **Chapter 9 is excluded** from both ports: a distributed actor platform.
  `examples/ch09-distributed-actor-model/README.md` explains what it demonstrates, gives its size
  and links to the TypeScript repo.

## A note that reads as drift unless stated

- **ch02's example goes beyond its upstream original.** In the TypeScript repo,
  `ch02-environment` is a monorepo / devcontainer setup whose only runnable part is a small
  `apps/agent-console` that renders already-resolved settings and checks nothing. Both replicas
  turned it into an `agent-console` CLI that actually checks the machine, because a chapter about
  your environment is better taught by a probe you can run than by a directory layout you read. It
  is a port that grew on purpose, not a port that drifted.

## Verified equivalences

Where a port could be checked against the original directly, it was — these checks have caught real
bugs in the past and are re-run rather than assumed:

- **Chapter 11 (A2A)** — the PHP vendor and the TypeScript vendor were both booted and their
  `/.well-known/agent-card.json` compared field by field. `name`, `description`, `url`, `skills` and
  `additionalInterfaces` are **identical**. Two differences remain, both documented deviations of the
  `andreibesleaga/a2a-php` SDK: the card advertises `protocolVersion` **0.3.0** where the TypeScript
  says 1.0.0, and the SDK adds `stateTransitionHistory` plus five optional fields the hand-rolled
  TypeScript card omits. (v0.3.0's wire shapes actually match the TypeScript example's frames more
  closely than real v1.0 would.)
- **Chapters 6 & 7** — the vendored buffer copies are compared by checksum; see the namespace note
  above.
- **Chapter 15** — `policies.yml` and the test fixtures are diffed against the TypeScript files.
- **Chapter 17** — the disclaimer text, both prompt builders and both Markdown report templates are
  compared against the TypeScript originals.

## Verification you can re-run yourself

See [README → Verifying this repo](./README.md#verifying-this-repo).
