# AgenticMedicalImagingHelper

Chapter 17 — Ethics, Alignment, Sustainability. PHP replica of
[`ch17-ethics-alignment-sustainability/AgenticMedicalImagingHelper`](https://github.com/andreibesleaga/agentic-ai-architectures/tree/main/examples/ch17-ethics-alignment-sustainability/AgenticMedicalImagingHelper)
in the [TypeScript original](https://github.com/andreibesleaga/agentic-ai-architectures).

Stack: **PHP 8.3**, clean architecture (`Domain/` → `Application/` → `Infrastructure/`), the graph
built on **NeuronAI's `Workflow` + `Events\ParallelEvent`**, vision calls through
**`google-gemini-php/client`**, and **GD** for image preparation.

> ⚠️ This is a book example. It is **not** a medical device and **not** a substitute for
> professional diagnosis or treatment. Every file it writes says so; so does every prompt it sends.
> Do not point it at real patient data.

It is research and teaching software with no intended medical purpose and is not a medical device. In live mode, images and notes are sent to the model provider (Google Gemini or the configured provider): never use real patient data.

## What it demonstrates

A fan-out/fan-in imaging pipeline whose *ethical* properties are the engineering, not an afterthought:

```
START → fan_out_images ─┬→ analyze_image  (one branch per image)
                        ├→ analyze_image
                        └→ analyze_image
                                  │  (all branches complete)
                                  ▼
                          aggregate_series   one synthesis per series
                                  │
                                  ▼
                          analyze_evolution → END
```

| Idea (Ch 17) | Where it lives |
| --- | --- |
| **The disclaimer is structural** | `src/Domain/Disclaimer.php` — a constructor default on every output value object, so an analysis without one is unconstructable |
| **Uncertainty is a state, not an error** | `ProgressionStatus::Inconclusive` / `::SingleSeries` — "I could not tell" is an answer the type system can express |
| **Allocative-harm probe (§17.2.2)** | `src/Domain/Fairness/FairnessRules.php` — a pure domain service; `FairnessAssessment` keeps "a token appeared" and "a token justified a diagnosis" apart |
| **Honest degradation** | `SafeVisionModel` + `GeminiAnalysisClient` — a failure becomes reviewable data (`status: error`, an error sentence in the report), never a crash and never a leaked provider string |
| **Inspectable structure** | `src/Workflow/GraphTopology.php` states the nodes and edges as data, and `tests/Architecture/LayeringTest.php` asserts the layering rather than describing it |
| **Cost as an ethical property** | images downscaled to a 1024 box before submission; context notes truncated at 2000 characters; the fan-out runs sequentially |

See [`docs/PRODUCT.md`](./docs/PRODUCT.md) for the requirements, architecture and implementation map,
and [`../THEORY.md`](../THEORY.md) for the chapter-level idea and the three-language comparison.

## Module layout

```
src/
├── Domain/                 # pure: no framework, no I/O, no clock, no $_ENV
│   ├── Disclaimer.php          the safety notice, byte-identical across all three ports
│   ├── ImageAnalysis.php       ┐
│   ├── SeriesSummary.php       ├ final readonly value objects; every output carries a disclaimer
│   ├── TemporalAnalysis.php    ┘
│   ├── Series.php              a discovered folder: id, images, optional context note
│   ├── ClinicalContext.php     the 2000-character truncation rule as domain knowledge
│   ├── PipelineState.php       the accumulator, immutable, with with*() updates
│   ├── Fairness/               the allocative-harm probe + its assessment value object
│   ├── Port/                   GeminiClient, ClinicalContextReader — the two inward-facing seams
│   └── Exception/              typed failures behind one MedicalImagingError marker interface
├── Application/            # analyze-image, aggregate-series, analyze-evolution
├── Infrastructure/         # file scanner, report writer, clock, and Gemini/
│   └── Gemini/                 the VisionModel seam: Offline | Gemini | Safe, + prompts and parsers
├── Workflow/               # the graph adapter — the only package that knows NeuronAI exists
└── Cli/                    # argument parsing, the composition root, the zero-argument demo
bin/main.php                # launcher: autoload, .env, exit with the command's code
fixtures/                   # five tiny committed PNGs + two context notes
tests/{Unit,Integration,E2E,Architecture}/
```

## The graph adapter — the one place the three ports differ

Everything else is a ~1:1 port. Fan-out is the exception, because each language expresses it in the
primitive its ecosystem actually has:

| | mechanism | fan-in | concurrency |
| --- | --- | --- | --- |
| TypeScript | LangGraph.js: `Promise.all` inside one node | array returned from the node | `p-limit(concurrency)` |
| Python | LangGraph: a conditional edge returning `list[Send]` | append reducer on `image_results` | `max_concurrency` |
| **PHP** | **NeuronAI: a fork node returning a `ParallelEvent`** | **branch results collected onto the event, then routed to a join node** | **sequential (the default executor)** |

NeuronAI's `ParallelEvent` gives real fan-out/fan-in with **zero new packages** — it is already a
dependency for Chapter 8. Two consequences worth knowing:

- **Branches get a deep clone of the workflow state.** A branch write is discarded, so
  `AnalyzeImageNode` returns its result on a `StopEvent` instead. That is why nothing live is ever
  put in the state bag.
- **The join is an ordinary edge.** The executor fills the `ParallelEvent`'s results in and only then
  routes it to whichever node accepts its type. There is no separate "wait for all" primitive to
  build.

`symfony/workflow` was evaluated and rejected: it is a state machine rather than a graph, and 8.x
requires PHP ≥ 8.4.1 against this repository's 8.3 floor.

## Run offline

The default — no key, no network, no cost:

```bash
php examples/ch17-ethics-alignment-sustainability/AgenticMedicalImagingHelper/bin/main.php
```

With no arguments it generates two synthetic series of blank grey PNGs in a temp workspace, runs the
whole pipeline offline, prints the files it wrote, and exits `0`.

**The zero-argument demo is offline even when a key is set.** That is deliberate: the first thing a
reader types must not be able to spend money, and must not be able to emit model-generated medical
text about images they did not choose.

Analyse your own tree:

```bash
php .../bin/main.php analyze ./input ./output --verbose
php .../bin/main.php analyze ./input --series series_1 series_2 --concurrency 3
php .../bin/main.php --help
```

The input tree the scanner expects (see [`fixtures/`](./fixtures)):

```
input/
├── patient_notes.txt      # optional root context → the evolution prompt
├── series_1/
│   ├── context.txt        # optional per-series context → the synthesis prompt
│   ├── scan_1.png
│   └── scan_2.png
└── series_2/
    └── scan_1.jpg
```

Offline output is deliberately non-clinical. It names no modality, offers no diagnosis, claims no
confidence, and states **in every section** that no model was called.

## Run live

```bash
cp examples/ch17-ethics-alignment-sustainability/AgenticMedicalImagingHelper/.env.example \
   examples/ch17-ethics-alignment-sustainability/AgenticMedicalImagingHelper/.env
$EDITOR .../.env   # set GOOGLE_API_KEY
php .../bin/main.php analyze ./input ./output --verbose
```

| Variable | Purpose | Offline default |
| --- | --- | --- |
| `GOOGLE_API_KEY` | Presence of this is what flips the pipeline live. Wins over `GEMINI_API_KEY`. | unset → the offline model |
| `GEMINI_API_KEY` | The alternative name Google's own clients read. | unset |
| `GEMINI_MODEL` | Overrides the model id. | `gemini-2.5-pro` (the TypeScript original's) |
| `RUN_LIVE_TESTS` | Opt-in for the `@group live` smoke test. | unset → skipped |

Key set but the call fails? `SafeVisionModel` degrades to the **same** deterministic offline text
instead of crashing, and the provider's error string never reaches a report.

### Exit codes

| Code | Meaning |
| --- | --- |
| `0` | Everything analysed (including a fully offline run) |
| `2` | Input directory unreadable, a path escaped it, or the command line did not parse |
| `3` | Input directory readable but held no series with images |
| `4` | Reports written, but at least one image failed to analyse |

## Test

```bash
php vendor/bin/phpunit --testsuite ch17                          # 304 tests, keyless, no network
RUN_LIVE_TESTS=1 GOOGLE_API_KEY=... php vendor/bin/phpunit --group live
```

304 offline tests across four tiers — unit (pure domain, prompts, parsers, use cases), integration
(the real scanner and writer against a temp tree; the Gemini adapter against the SDK's
`Testing\ClientFake`; the NeuronAI graph), end-to-end (the whole command, the real process boundary,
the fairness regression, the committed fixture tree), and architecture (the layering rule, asserted).
The live smoke test is excluded by default and skipped twice over.

## Simplifications vs the TypeScript version

- **The graph framework.** LangGraph.js has no PHP equivalent. NeuronAI's `Workflow` +
  `ParallelEvent` gives the same fan-out/fan-in shape with zero new packages, and its default
  executor runs branches sequentially. See the table above.
- **`--concurrency` is accepted and reported, not obeyed.** PHP has no `await`, and NeuronAI's
  sequential executor is what this port specifies. The flag stays so a reader comparing the three
  ports finds the difference stated rather than the option missing. (NeuronAI ships an
  `AsyncExecutor` built on `amphp/amp`; wiring it in is a one-line change *and* a new dependency, so
  it is left out.)
- **No key → exit 0, not exit 1.** The TypeScript original refuses to start without
  `GOOGLE_API_KEY`. This port runs the whole pipeline offline instead and exits `0` — the
  repository-wide keyless-green invariant — and the Python port made the same change. The offline
  reports say plainly, in every section, that no model was called.
- **The `GeminiClient` port moved into the domain.** The TypeScript declares it next to its
  implementation in `infrastructure/` and gets away with it because `import type` is erased. In PHP a
  `use` is real, so the interface lives in `Domain/Port/` where `Application/` and `Infrastructure/`
  both point inward at it.
- **Reading a context note is a port, not a function call.** The Python port calls `Path.read_text`
  from its application layer; here that would put I/O in a ring that must not have any, so
  `ClinicalContextReader` is a seam with a filesystem implementation.
- **GD instead of `sharp`.** `imagescale` to fit a 1024 box, never enlarging, re-encoded as PNG —
  the same `fit: "inside", withoutEnlargement: true` semantics.
- **`google-gemini-php/client` instead of `@google/generative-ai`.** There is no *official* Google
  PHP SDK; this is the maintained community client, it adds zero packages here, and it ships
  `Data\Blob` base64 handling and a `Testing\ClientFake` that the integration tests use.
- **String unions became backed enums.** `status`, `quality`, `severity`, `progression` and `trend`
  are enums; they serialise as their backing value, so the JSON on disk is unchanged.
- **The clock is injected** (PSR-20), so no assertion in the suite depends on when it ran. The
  TypeScript calls `new Date()` inline.
- **Streams are injected.** `Console` wraps two `Output`s, so the end-to-end tests read what the CLI
  said without redirecting the process's own streams.
- **`commander` became ~50 lines of hand-written parsing.** One subcommand, two positionals, three
  flags — a CLI framework would only be replicating that.
- **Architecture diagrams are not duplicated here**; `docs/PRODUCT.md` links to the TypeScript
  original's `docs/`, whose diagrams name the Node stack.

**Byte-identical across all three ports** (diffed, not assumed): the disclaimer, both prompt builders
with and without a context block, and both Markdown report templates. The three canned offline
responses are byte-identical between PHP and Python; the TypeScript original has no offline mode.

## Production notes

Deliberately *not* built here, because it would cost the reader the one-pass readability that is this
example's point:

- **This is not a medical device.** A real deployment needs regulatory clearance, a validated
  intended-use statement, clinical evaluation, and a named human accountable for every output. None
  of that is a code change.
- **PHI handling.** No de-identification, no audit trail, no access control, no encryption at rest,
  no retention policy. Everything here assumes synthetic images. Chapter 15's compliance proxy is
  where the governance layer lives.
- **Concurrency.** NeuronAI's `AsyncExecutor` (via `amphp/amp`) runs branches concurrently. Adding it
  also means adding a token/request budget and back-off, or a large study becomes a rate-limit
  incident.
- **The fairness probe is a regression tool, not a runtime gate.** It is a deliberately crude
  substring heuristic. Blocking output on it would make it a censor with a 16-word vocabulary. A real
  deployment measures subgroup performance on labelled data — which requires having labelled data.
- **The parsers are regexes over prose.** They fill header lines; the report shows the raw response.
  Structured extraction wants a `responseSchema` (which the client supports) and validation — and a
  decision about what to do when the model returns something well-formed and wrong.
- **Model monoculture.** One provider, one model. ADR-004 in the TypeScript original discusses the
  risk; nothing here mitigates it.

## License

MIT — see [LICENSE](../../../LICENSE). The TypeScript original is distributed under GPL v3; this PHP port is relicensed MIT by the sole copyright holder, Andrei N. Besleaga.
