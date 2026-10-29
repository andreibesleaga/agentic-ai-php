# research-loop

Chapter 4 §4.8 — The Agentic Shift. PHP replica of
[`ch04-agentic-shift/research-loop`](https://github.com/andreibesleaga/agentic-ai-architectures/tree/main/examples/ch04-agentic-shift/research-loop)
in the [TypeScript original](https://github.com/andreibesleaga/agentic-ai-architectures).

Stack: **PHP 8.3** + the **official `anthropic-ai/sdk`**, behind a four-implementation client seam.
No orchestration framework — the loop is written out by hand, because the loop is the lesson.

## What it demonstrates

An autonomous ReAct research agent. A classical pipeline decides its steps at design time; this loop
decides them at run time:

```
Thought  -> the model emits a tool_use block
Act      -> the ACI boundary validates it, then web_search runs
Observe  -> the result goes back as a tool_result
...      -> repeat, until the model answers with text instead
```

| Pattern | Where it lives |
| ------- | -------------- |
| **Tool-Calling / ACI** | `src/WebSearchTool.php` + `src/WebSearchInput.php` — validated *before* execution |
| **ReAct Loop** | `src/Loop.php` — `while (iter < maxIter)` with Thought → Act → Observe |
| **State Checkpointing** | `src/CheckpointStore.php` — one JSON file rewritten after every super-step |
| **Actor Model embryo** | each `threadId` owns its private state; no shared mutable globals |
| **The LLM seam** | `src/Anthropic/` — one interface, four implementations, zero network in tests |

See [`docs/PRODUCT.md`](./docs/PRODUCT.md) for the PRD / SPEC / user stories / architecture.

## Module layout

```
src/
├── Loop.php             # the ReAct loop — port of loop.ts
├── LoopConfig.php       # model, MAX_ITER = 6, max_tokens = 1024 (the TS values, verbatim)
├── WebSearchTool.php    # tool definition + ACI validation + the stub search — port of tools.ts
├── WebSearchInput.php   # validated arguments; you cannot hold an invalid one
├── Checkpoint.php       # one thread's durable state
├── CheckpointStore.php  # JSON load/save — port of checkpoint.ts
├── Trace.php            # the trace seam: ConsoleTrace (PSR-20 clock) | RecordedTrace
├── DotEnv.php           # minimal .env reader (the TS `dotenv/config`)
└── Anthropic/           # the client seam over the official SDK — see below
bin/main.php             # CLI entry point; the only place that reads the environment
tests/
├── Unit/                # pure logic: tool/ACI, checkpoint, block narrowing, loop behaviour
├── Integration/         # the client against a Guzzle MockHandler; the three-arm seam
└── E2E/                 # `php bin/main.php` at the process boundary + the live smoke test
```

## The `MessagesClient` seam

Anthropic publishes an **official PHP SDK** — [`anthropic-ai/sdk`](https://packagist.org/packages/anthropic-ai/sdk)
— and this example uses it. The TypeScript original uses `@anthropic-ai/sdk` and the Python port uses
`anthropic`, so all three ports now talk to their provider the way a real integration would.

The SDK is not called directly from the loop. It sits behind one small `MessagesClient` interface
with four implementations:

| Implementation | Used when |
| -------------- | --------- |
| `AnthropicClient` | a key is set — a thin adapter over the official SDK, which is **constructor-injected** |
| `OfflineClient` | no key — a deterministic Thought → Act → Observe → Answer trace |
| `SafeClient` | a key is set, wrapping the real client: any throw degrades to `OfflineClient` |
| `ScriptedClient` | tests — an ordered queue of canned turns, the twin of the TS `mockClient([...])` |

That interface is the **offline-fallback seam**, not a mock of HTTP. It is why the whole suite runs
keyless without opening a socket, and why the loop, the checkpoint and the trace never see an SDK
type — swapping providers, or dropping to raw HTTP, touches exactly one file.

Because the SDK is injected, integration tests hand it a PSR-18 transport
(`RequestOptions::with(transporter: …, maxRetries: 0)`) backed by a Guzzle `MockHandler`.
One trap worth knowing: **a mocked response must carry `content-type: application/json`**, or the
SDK's decoder returns a `Generator` and `create()` fails in a way that looks nothing like the real
cause.

`ContentBlocks` survives the move to the SDK, but its job narrowed. The SDK hands back content
already hydrated into `TextBlock` / `ToolUseBlock`, so no narrowing is needed on the *wire* path.
What still needs it is the **checkpoint file**: a resumed thread is JSON off disk, which is `mixed`
until proven otherwise. PHPStan runs at level 9, so that narrowing is not optional — it remains the
boundary-validation lesson, just applied where the boundary actually is.

**Why not the SDK's `toolRunner()`?** The SDK ships a helper that runs the whole tool-use loop for
you. Using it here would delete the one thing this chapter exists to teach. The loop is the lesson,
so it is driven with `messages->create()` by hand. That is the general rule this repo follows:
prefer a maintained library — unless the library hides the mechanism the chapter is about.

*(On Gemini, used by other chapters: there is no official Google PHP SDK. Maintained community
clients exist — `google-gemini-php/client`, `gemini-api-php/client` — and are listed in
[`awesome-ai-php`](https://github.com/andreibesleaga/awesome-ai-php).)*

## Run offline

The default — no key, no network, no cost:

```bash
php examples/ch04-agentic-shift/research-loop/bin/main.php
php examples/ch04-agentic-shift/research-loop/bin/main.php "How does ReAct differ from Chain-of-Thought?"
```

It prints `mode: offline (deterministic client)`, walks the full trace, and exits `0`.
Default question: *"What is the current status of the EU AI Act's GPAI enforcement timeline?"*

### Resume from a checkpoint

Every super-step writes `checkpoints/<thread-id>.json`. Pass the same id to resume a crashed run:

```bash
THREAD_ID=<previous-id> php examples/ch04-agentic-shift/research-loop/bin/main.php "your original question"
```

If that session already ended with an answer, the loop returns it **without calling the model**.

## Run live (env vars)

```bash
cp examples/ch04-agentic-shift/research-loop/.env.example examples/ch04-agentic-shift/research-loop/.env
$EDITOR examples/ch04-agentic-shift/research-loop/.env   # set ANTHROPIC_API_KEY
php examples/ch04-agentic-shift/research-loop/bin/main.php
```

| Variable | Purpose | Offline default |
| -------- | ------- | --------------- |
| `ANTHROPIC_API_KEY` | Presence of this is what flips the loop live. | unset → deterministic client |
| `MODEL` / `ANTHROPIC_MODEL` | Overrides the model id (`ANTHROPIC_MODEL` wins). | `claude-sonnet-4-6` (the TS model) |
| `THREAD_ID` | Resume a previous session. | generated per run |
| `CHECKPOINT_DIR` | Where checkpoint files are written. | this example's `checkpoints/` |
| `RUN_LIVE_TESTS` | Opt-in for the `@group live` smoke test. | unset → skipped |

Key set but the call fails? The loop degrades to the **same** deterministic trace instead of
crashing, and never leaks the provider's error (`SafeClient`; tested).

## Test

```bash
php vendor/bin/phpunit --testsuite ch04                     # 95 tests, keyless, no network
RUN_LIVE_TESTS=1 ANTHROPIC_API_KEY=... php vendor/bin/phpunit --group live
```

95 offline tests: 73 unit, 20 integration, 2 end-to-end at the process boundary, plus the live smoke
test (excluded by default). `tests/Unit/Loop*Test.php` carries the case-for-case translation of
`tests/loop.test.ts`; `WebSearch*Test` translates `tests/tools.test.ts`; `CheckpointStoreTest`
translates `tests/checkpoint.test.ts`. Every temp artifact goes to a temp directory, never the repo
tree.

## Simplifications vs the TypeScript version

- **Same SDK family, hand-driven loop.** The TypeScript original uses `@anthropic-ai/sdk`; this port
  uses the official PHP equivalent, `anthropic-ai/sdk`. Same endpoint, same model id, same
  `max_tokens`, same tool schema. The one deliberate divergence: neither port delegates the tool-use
  loop to the SDK's runner, because writing that loop out is the chapter's subject.
- **Validation.** Zod becomes a value object: `new WebSearchInput($query)` throws
  `InvalidToolInputException` below three characters, so an invalid input is unrepresentable rather
  than merely rejected. Unknown keys are ignored, matching zod's default `strip`.
- **Tool calls run sequentially.** The TypeScript uses `Promise.all` over the tool_use blocks. PHP
  here is synchronous, so parallel tool calls are executed in order — the observable result is
  identical (all results still travel back in one user message), only the wall-clock differs.
- **The client is injected, not a module global.** `loop.ts` exports a mutable `client` plus a
  `_setClient()` test hook; here every collaborator is a constructor argument, so tests need no
  patching and no global is ever mutated.
- **Offline mode added.** `loop.ts` constructs `new Anthropic()` at import time and simply fails
  without a key. This port runs the full loop keyless — the repo-wide keyless-green invariant — and
  falls back to the same trace if a live call raises.
- **Trace, clock and filesystem are seams.** `log()` in the TypeScript reads `new Date()` and calls
  `console.log` directly; here `ConsoleTrace` takes a PSR-20 `ClockInterface`, so no assertion in
  the suite depends on the wall clock.
- **Errors.** Typed exceptions implementing a per-example `ResearchLoopError` marker interface. The
  marker is an interface rather than a base class so each error still extends the most accurate SPL
  exception while callers keep one type to catch.
- **Architecture diagrams** are not duplicated here; `docs/PRODUCT.md` links to the TypeScript
  original's `docs/` (the architecture is unchanged, but those diagrams name the Node/SDK stack).

## Production notes

How this would change at scale — deliberately *not* built here, because it would cost the reader the
one-pass readability that is this example's point:

- **Checkpoints.** One JSON file per thread is not concurrency-safe: two processes resuming the same
  thread will clobber each other. Production wants an atomic write (temp file + `rename`) at minimum,
  and realistically a row per thread in Postgres or DynamoDB with optimistic locking on `iter`, plus
  a retention policy — transcripts grow without bound.
- **Transport.** Retry, backoff and `retry-after` handling come from the official SDK, which is one
  of the better arguments for using it rather than hand-rolling HTTP. Note that the integration
  tests deliberately construct it with `maxRetries: 0` so a mocked failure fails once, immediately,
  instead of being retried into a slow test. What the SDK does *not* decide for you is the
  per-request time budget and what a exhausted-retries failure should degrade to — here that is
  `SafeClient`'s job, and in production it is a deliberate design choice, not a default.
- **Budget.** `MAX_ITER` bounds *turns*, not tokens. A production loop also tracks cumulative token
  spend and stops on cost, not just on iterations (Chapter 14 builds that).
- **Observability.** `Trace` writes to stdout. Swap in an implementation that emits OpenTelemetry
  spans — one span per super-step, tool name and latency as attributes — and the loop code does not
  change. That substitution is the whole reason the seam exists.
- **The tool stub.** `WebSearchTool::search()` returns a synthetic string. Wire in Tavily, Brave or
  Exa there; nothing else in the loop has to change.

## License

MIT — see [LICENSE](../../../LICENSE).
