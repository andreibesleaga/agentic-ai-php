# research-loop

Chapter 4 §4.8 — The Agentic Shift. PHP replica of
[`ch04-agentic-shift/research-loop`](https://github.com/andreibesleaga/agentic-ai-architectures/tree/main/examples/ch04-agentic-shift/research-loop)
in the [TypeScript original](https://github.com/andreibesleaga/agentic-ai-architectures).

Stack: **PHP 8.3** + **Guzzle** + a **vendored ~70-line `AnthropicClient`**. No new Composer
dependencies; no orchestration framework.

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
└── Anthropic/           # the vendored micro-client — see below
bin/main.php             # CLI entry point; the only place that reads the environment
tests/
├── Unit/                # pure logic: tool/ACI, checkpoint, block narrowing, loop behaviour
├── Integration/         # the client against a Guzzle MockHandler; the three-arm seam
└── E2E/                 # `php bin/main.php` at the process boundary + the live smoke test
```

## The vendored `AnthropicClient`

`src/Anthropic/` is a self-contained ~70-line client for `POST /v1/messages` — the exact slice this
example needs and nothing more. Four implementations sit behind one `MessagesClient` interface:

| Implementation | Used when |
| -------------- | --------- |
| `AnthropicClient` | a key is set — real HTTPS through an **injected** Guzzle client |
| `OfflineClient` | no key — a deterministic Thought → Act → Observe → Answer trace |
| `SafeClient` | a key is set, wrapping the real client: any throw degrades to `OfflineClient` |
| `ScriptedClient` | tests — an ordered queue of canned turns, the twin of the TS `mockClient([...])` |

`ContentBlocks` is the single place a `mixed` from the wire (or from a checkpoint file) becomes a
typed shape. PHPStan runs at level 9, so that narrowing is not optional — it is the boundary
validation lesson, expressed as a type.

**Why vendor at all?** Anthropic does publish an official PHP SDK (`anthropic-ai/sdk`), and
maintained community Gemini clients exist (`google-gemini-php/client`, `gemini-api-php/client` —
both listed in [`awesome-ai-php`](https://github.com/andreibesleaga/awesome-ai-php)); there is no
*official Google* PHP SDK. This repo vendors anyway, deliberately: 70 readable lines show the whole
request/response contract a reader would otherwise have to take on faith, the example gains no new
dependency, and it mirrors Chapter 7's vendored buffer. Reach for the official SDK in production —
vendor when the wire protocol *is* the lesson.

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
| `CHECKPOINT_DIR` | Where checkpoint files are written. | `./checkpoints` |
| `RUN_LIVE_TESTS` | Opt-in for the `@group live` smoke test. | unset → skipped |

Key set but the call fails? The loop degrades to the **same** deterministic trace instead of
crashing, and never leaks the provider's error (`SafeClient`; tested).

## Test

```bash
php vendor/bin/phpunit --testsuite ch04                     # 92 tests, keyless, no network
RUN_LIVE_TESTS=1 ANTHROPIC_API_KEY=... php vendor/bin/phpunit --group live
```

92 offline tests: 73 unit, 17 integration, 2 end-to-end at the process boundary, plus the live smoke
test (excluded by default). `tests/Unit/Loop*Test.php` carries the case-for-case translation of
`tests/loop.test.ts`; `WebSearch*Test` translates `tests/tools.test.ts`; `CheckpointStoreTest`
translates `tests/checkpoint.test.ts`. Every temp artifact goes to a temp directory, never the repo
tree.

## Simplifications vs the TypeScript version

- **No SDK.** The TypeScript original uses `@anthropic-ai/sdk`. This port vendors a ~70-line client
  (see above). Same endpoint, same headers, same model id, same `max_tokens`, same tool schema.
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
- **Transport.** The vendored client has no retry, no backoff, and no rate-limit handling. A real
  deployment retries `429`/`5xx` with jittered exponential backoff, honours the `retry-after`
  header, and sets a per-request budget. That is roughly 40 more lines and three more branches —
  which is exactly why the official SDK exists.
- **Budget.** `MAX_ITER` bounds *turns*, not tokens. A production loop also tracks cumulative token
  spend and stops on cost, not just on iterations (Chapter 14 builds that).
- **Observability.** `Trace` writes to stdout. Swap in an implementation that emits OpenTelemetry
  spans — one span per super-step, tool name and latency as attributes — and the loop code does not
  change. That substitution is the whole reason the seam exists.
- **The tool stub.** `WebSearchTool::search()` returns a synthetic string. Wire in Tavily, Brave or
  Exa there; nothing else in the loop has to change.

## License

MIT — see [LICENSE](../../../LICENSE).
