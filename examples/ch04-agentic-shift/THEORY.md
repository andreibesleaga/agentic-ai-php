# Chapter 4 — The Agentic Shift

*Short orientation for the PHP port. Summarised in this repository's own words.*

## The core idea

The shift is from a **fixed pipeline** to a **model-driven loop**. A classical script decides in
advance which steps run; an agent decides at run time — think, call a tool, read the observation,
decide whether to go again or answer. Two things keep that honest: an **iteration ceiling**, so a
runaway loop cannot burn unbounded tokens, and a **checkpoint** after every super-step, so a crash
resumes instead of restarting.

## How it applies to this chapter's example

`research-loop/` is the smallest complete version: `src/Loop.php` is the ReAct loop,
`src/WebSearchTool.php` + `src/WebSearchInput.php` are the one typed tool and its ACI boundary,
`src/CheckpointStore.php` + `src/Checkpoint.php` are the durable state, and
`src/LoopConfig.php` holds the ceiling (`MAX_ITER = 6`). `src/Anthropic/` is the provider seam.

**All three ports use the official Anthropic SDK, and none of them uses its tool-runner helper.**
Writing the Think → Act → Observe loop out by hand *is* the chapter; a helper that runs it for you
would delete the subject.

## The three ports side by side

| | TypeScript (original) | Python | PHP (this repo) |
| --- | --- | --- | --- |
| SDK | `@anthropic-ai/sdk` 0.51.0 (print baseline) | `anthropic` (`AsyncAnthropic`) | **`anthropic-ai/sdk`** (official) |
| Tool loop | hand-written in `src/loop.ts` | hand-written in `src/loop.py` | hand-written in `src/Loop.php` |
| Tool-argument validation | `zod` (`WebSearchInput.parse`) | `pydantic` (`model_validate`) | hand-written `WebSearchInput` (query ≥ 3 chars) |
| Test seam | mutable module export + `_setClient()` | `AnthropicLike` protocol, client injected | `MessagesClient` interface, client injected |
| Offline arm | none — constructs a client at import, fails without a key | `OfflineAnthropic` / `SafeAnthropic` / `ScriptedAnthropic` | `OfflineClient` / `SafeClient` / `ScriptedClient`, chosen by `ClientFactory` |
| Concurrency | `async`, tool results via `Promise.all` | `async` | synchronous — one tool per super-step, no event loop needed |
| Trace clock | `new Date()` inline | injected | injected (PSR-20) via `Trace` / `ConsoleTrace` |
| Ceiling / model | `MAX_ITER = 6`, `claude-sonnet-4-6` | same | same |

The checkpoint file format (`threadId` / `messages` / `iter`) is shared, so a checkpoint written by
any of the three can be read by the other two. The one behavioural addition in both ports is the
**offline-fallback arm** the TypeScript lacks: no key, or a key whose call throws, produces the same
deterministic trace rather than an error.
