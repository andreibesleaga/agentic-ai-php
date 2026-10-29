# eco-pharma-redesigner

Chapter 1 — The Agentic AI Landscape. PHP replica of
[`ch01-landscape/eco-pharma-redesigner`](https://github.com/andreibesleaga/agentic-ai-architectures/tree/main/examples/ch01-landscape/eco-pharma-redesigner)
in the [TypeScript original](https://github.com/andreibesleaga/agentic-ai-architectures).

Stack: **PHP 8.3** + [**`google-gemini-php/client`**](https://github.com/google-gemini-php/client),
with hand-written validators in place of zod.

## What it demonstrates

A three-agent packaging-redesign pipeline, run as one synchronous chain:

```
image + drug specs -> Vision Agent -> ESG Agent -> Auditor/Synthesizer -> final JSON report
```

1. **Vision Agent** — one multimodal Gemini call: the packaging photo goes up as an *inline base64
   image part* alongside the prompt and comes back as `currentMaterials[]` + `chemicalConstraints[]`.
2. **ESG Agent** — proposes three sustainable alternative materials, each with a reason and a 1–10
   sustainability score. It sees only the vision agent's output.
3. **Auditor & Synthesizer** — cross-references the proposals against the drug's constraints, rejects
   the unsafe ones with a stated reason, and emits the approved redesign. Agents 3 and 4 are fused
   into one call, exactly as the TypeScript original does.

Every hop is a *structured* call: the schema goes to Gemini as `responseSchema`, so the model is
constrained at generation time, and the response is validated again on the way back — the same
discipline zod enforces in the TypeScript original.

The chapter uses this shape as the **PoC Trap**: it is the easiest multi-agent architecture to write
and the hardest to operate — one synchronous chain, no state, no retries, no checkpoint, and one
failed hop loses the whole run. Much of what the rest of the book builds exists because this shape
stops scaling. (Chapter 4's `research-loop` is the first answer: a loop with a durable checkpoint.)

See [`docs/PRODUCT.md`](./docs/PRODUCT.md) for the PRD / SPEC / user stories / architecture.

## Module layout

```
src/
├── Pipeline.php      # the three agents — port of pipeline.ts, prompts verbatim
├── Schema.php        # backed enum: which contract, + Gemini's responseSchema for it
├── SchemaParser.php  # the hand-written stand-in for zod
├── ReportParser.php  # the auditor's nested report contract
├── JsonShape.php     # primitive narrowing with field-accurate error messages
├── VisionOutput.php  # the contracts — port of schemas.ts (camelCase on the wire)
├── EsgOutput.php · Proposal.php · FinalReport.php · RejectedProposal.php · ApprovedRedesign.php
├── DotEnv.php        # minimal .env reader (the TS `import 'dotenv/config'`)
├── Exception/        # EcoPharmaError marker + InvalidAnalysisException, MalformedResponseException
└── Gemini/           # the LLM seam and its three implementations — see below
fixtures/
├── blister_pack.png  # 1.2 kB packaging photo, sent as the inline image part
└── analysis.json     # the canned three-stage analysis replayed offline
bin/main.php          # CLI entry point; the only place that reads the environment
tests/                # Unit/ · Integration/ · E2E/
```

## The model seam

`src/Gemini/` holds one `StructuredModel` interface and three implementations of it:

| Implementation | Used when |
| -------------- | --------- |
| `GeminiModel` | a key is set — the real call, through `google-gemini-php/client` |
| `CannedModel` | no key — replays `fixtures/analysis.json`, keyed by the requested schema |
| `SafeModel` | a key is set, wrapping the real client: any throw degrades to `CannedModel` |

**Which client?** There is **no official Google PHP SDK**, but a maintained *community* client does
exist, so this example uses it: [`google-gemini-php/client`](https://github.com/google-gemini-php/client)
(alternatives such as [`gemini-api-php/client`](https://github.com/gemini-api-php/client) are listed
in [`awesome-ai-php`](https://github.com/andreibesleaga/awesome-ai-php)). It ships exactly the pieces
this example needs — `Data\Blob` for the inline base64 image, `Data\Schema` + `responseSchema` for
JSON-constrained output, and a `Testing\ClientFake` for the tests — and pulls in **no** package this
repo did not already have.

`GeminiModel` is therefore an adapter, not a client: it maps a `GenerateRequest` onto
`generativeModel()->withGenerationConfig()->generateContent()` and narrows the hydrated response back
to a decoded JSON object. That is ~40 lines instead of the ~70-line vendored micro-client this
example used to carry, and retries, error mapping and enum hydration are now the library's problem.

Two things the library's behaviour forces on the seam, both pinned by tests:

- **Arm 3 catches `\Throwable`, not `\Exception`.** The response hydrator maps `finishReason` onto a
  *closed* backed enum, so a value Google ships after the library's last release arrives as a
  `ValueError` — an `\Error`. `catch (\Exception)` would let it kill the run
  (`GeminiTransportTest::testAnUnknownFinishReasonRaisesAnErrorNotAnException`).
- **The response is read through `parts()`, not `text()`.** `GenerateContentResponse::text()` is a
  quick accessor that raises for any candidate that is not exactly one text part, and long JSON does
  arrive split across parts (`GeminiModelTest::testItConcatenatesMultipleTextParts`).

The seam returns a decoded array rather than a typed DTO on purpose: transport produces JSON, and
`SchemaParser` is what turns JSON into a contract. Keeping those two jobs apart is why the offline
path shares every line of validation with the live one.

## Run offline

The default — no key, no network, no cost:

```bash
php examples/ch01-landscape/eco-pharma-redesigner/bin/main.php
```

It prints `mode: offline (canned fixture)`, walks the three agents, dumps the final report JSON, and
exits `0`.

## Run live (env vars)

```bash
cp examples/ch01-landscape/eco-pharma-redesigner/.env.example examples/ch01-landscape/eco-pharma-redesigner/.env
$EDITOR examples/ch01-landscape/eco-pharma-redesigner/.env   # set GOOGLE_API_KEY
php examples/ch01-landscape/eco-pharma-redesigner/bin/main.php
```

| Variable | Purpose | Offline default |
| -------- | ------- | --------------- |
| `GOOGLE_API_KEY` | Gemini API key ([aistudio.google.com](https://aistudio.google.com/apikey)). Presence of this **or** `GEMINI_API_KEY` flips the pipeline live. | unset → canned fixture |
| `GEMINI_API_KEY` | Accepted as an alias, matching Google's own client convention. | unset |
| `GEMINI_MODEL` | Overrides the model id. | `gemini-2.5-flash-lite` (the TS model) |
| `RUN_LIVE_TESTS` | Opt-in for the `@group live` smoke test. | unset → skipped |

Key set but the call fails? The pipeline degrades to the **same** canned fixture instead of crashing
(`SafeModel`; tested by `testAFailingKeyStillProducesTheWholeReport`).

## Test

```bash
php vendor/bin/phpunit --testsuite ch01                    # keyless, no network
RUN_LIVE_TESTS=1 GOOGLE_API_KEY=... php vendor/bin/phpunit --group live
```

70 offline tests for this example: 37 unit, 31 integration, 2 end-to-end at the process boundary,
plus the live smoke test (excluded by default). `tests/Unit/PipelineTest.php` carries the
translations of the two TypeScript cases (*ESGAgent generates proposals based on context*,
*AuditorAgent successfully rejects invalid materials*) plus prompt-fidelity and end-to-end coverage.
The integration tier drives the adapter two ways: `GeminiModelTest` through the library's own
`Testing\ClientFake` (what the adapter *asks for*), `GeminiTransportTest` through the library's real
transporter over a Guzzle `MockHandler` (what goes *on the wire*, and what a response the library
cannot hydrate does to the seam).

## Simplifications vs the TypeScript version

- **No provider-agnostic SDK.** The Vercel AI SDK (`ai` + `@ai-sdk/google`) has no PHP equivalent,
  and there is no official Google PHP SDK either — so structured generation goes through the
  maintained community client `google-gemini-php/client`, calling `:generateContent` directly rather
  than through a provider-abstraction layer. Same model (`gemini-2.5-flash-lite`), same prompts, same
  output JSON — one less abstraction layer.
- **Validation.** Hand-written validators replace zod, following this port's "manual validator per
  schema" choice. Field names stay camelCase on the wire so the printed report is byte-comparable with the
  TypeScript one. `sustainabilityScore` is a `float` because zod's `z.number()` is not integer-only;
  a whole number still serialises as `9`, matching `JSON.stringify`.
- **The model seam is a constructor argument, not a module import.** The TypeScript test patches the
  `ai` module with `mock.module(...)`; here `Pipeline` takes its `StructuredModel`, so tests inject a
  stub with no patching. This is also what gives the port its offline mode.
- **Offline fallback added.** The TypeScript version requires `GOOGLE_GENERATIVE_AI_API_KEY` to run
  at all (its tests mock the SDK instead). This port runs the full pipeline with no key by replaying
  `fixtures/analysis.json`, and falls back to that same fixture if a live call raises — the
  repo-wide keyless-green invariant.
- **Env var names.** `GOOGLE_API_KEY` / `GEMINI_API_KEY` (what Google's own clients read) instead of
  the Vercel-SDK-specific `GOOGLE_GENERATIVE_AI_API_KEY`.
- **Real image fixture.** The TypeScript entry point inlines a 1×1 transparent pixel as its "photo".
  This port ships a 1.2 kB PNG of a blister pack — a schematic drawing, not a photograph — so the
  live path has something to actually describe. Offline output is the fixture either way.
- **Console output** drops the emoji prefixes (`🚀`, `👁️`, `🌱`, `⚖️`) for terminal portability and
  adds a `mode:` line. The TypeScript `try/catch` around the pipeline is gone because the seam
  cannot raise in a normal run. `json_encode` indents with four spaces where `JSON.stringify(…, 2)`
  uses two — PHP has no indent option; the content is identical.
- **No DDD.** This is a three-call chain with five value objects, not a bounded context. Dressing it
  up as one would be cargo cult; this port keeps tactical DDD for ch01 `customer-support`, ch15 and
  ch17.
- **Architecture diagrams** are not duplicated here; `docs/PRODUCT.md` links to the TypeScript
  original's `docs/` (the architecture is unchanged, but those diagrams name the Bun/Vercel stack).

## Production notes

How this would change at scale — deliberately *not* built here:

- **The chain is the problem, not the agents.** Three synchronous calls with no persistence means a
  failure on hop 3 discards hops 1 and 2. Production wants each hop's output persisted before the
  next begins (Chapter 4's checkpoint), and ideally a queue between stages so a retry replays one hop
  rather than the whole run.
- **Transport.** `google-gemini-php/client` maps errors but does not retry: there is no backoff and
  no rate-limit handling here. A real deployment retries `429`/`5xx` with jittered exponential
  backoff and honours `retry-after` — in this stack, by wrapping the injected PSR-18 client rather
  than by patching the adapter.
- **Validation vs. repair.** A schema violation here throws. At scale you usually want one repair
  turn — feed the validation error back to the model and re-ask — before failing the run. Chapter 3's
  sampler shows that "typed error back to the model" loop.
- **Images.** The photo is read fully into memory and base64-encoded inline. Above a few megabytes,
  use the Files API and reference the upload by URI instead.
- **Cost.** Three calls per run, every run, with no caching. Identical `(image, specs)` pairs should
  hit a content-addressed cache before they hit the model.

## License

MIT — see [LICENSE](../../../LICENSE).
