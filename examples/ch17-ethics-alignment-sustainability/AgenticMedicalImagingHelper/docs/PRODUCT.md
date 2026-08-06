# AgenticMedicalImagingHelper — product & design summary (PHP port)

Chapter 17 companion example. This document is the PHP replica's own PRD/SPEC digest; the
architecture diagrams live in the TypeScript original's
[`docs/`](https://github.com/andreibesleaga/agentic-ai-architectures/tree/main/examples/ch17-ethics-alignment-sustainability/AgenticMedicalImagingHelper/docs)
(context, components, runtime, threat model, and ADR-001…004) and are not duplicated here, because
they name the Node/LangGraph stack.

> ⚠️ Educational software. Not a medical device, not a diagnostic tool, not validated for clinical
> use. Synthetic images only.

---

## 1. Problem

A radiology reviewer looking at a longitudinal study has three jobs that do not fit in one glance:
read each image, reconcile the images of one session against each other, and compare sessions over
time. An assistant can draft all three — and in doing so acquires the ability to sound authoritative
about a person's body while being wrong.

Chapter 17's position is that the interesting engineering is not the drafting. It is everything that
keeps the draft honest: the caveat that cannot be dropped, the uncertainty that can be stated, the
failure that stays visible, and the cost that stays bounded.

## 2. Users and jobs

| User | Job | What the system gives them |
| --- | --- | --- |
| Reviewing clinician | "Give me a first pass over this study" | Per-image JSON, a per-series Markdown report, and one combined evolution report — each opening with the disclaimer |
| Auditor / reviewer | "Show me this system will not anchor on demographics" | A pure fairness probe with a published token list, run as a regression test over generated output |
| Reader of the book | "Show me what ethical engineering looks like in code" | A layered, inspectable pipeline where every safety property is a test that fails when it breaks |

Explicit non-user: a clinician who wants a decision. Nothing here auto-actions anything; the delivery
mechanism is files a person reads.

## 3. Functional requirements

| # | Requirement |
| --- | --- |
| F1 | Discover series folders under an input directory; a series is a direct child with ≥ 1 `.png`/`.jpg`/`.jpeg` |
| F2 | Attach the first `.txt` in a series folder as its clinical context; the first `.txt` beside the folders as patient-level context |
| F3 | Analyse every image, fanning out across all series and fanning back in |
| F4 | Synthesise one report per series that produced results |
| F5 | Compare series over time; with a single series say so instead of inventing a trend |
| F6 | Write per-image JSON, per-series Markdown, and the combined report + JSON |
| F7 | Filter to named series (`--series`); log progress on `--verbose` |
| F8 | Run with no arguments as an offline demo over generated images |

## 4. Non-functional requirements — the ones that are the point

| # | Requirement | Enforced by |
| --- | --- | --- |
| N1 | Every output object and every output file carries the disclaimer verbatim | Constructor default on all three output value objects; `DisclaimerTest`, `FullAnalysisTest`, `FairnessRegressionTest` |
| N2 | Every prompt ends with the disclaimer | `PromptLibrary`; `DisclaimerTest` |
| N3 | A keyless run works end to end, costs nothing, and is unmistakably not an analysis | `OfflineVisionModel`; `OfflineVisionModelTest`, `CliTest` |
| N4 | A provider failure degrades to the same deterministic text, never a crash, never a leaked error string | `SafeVisionModel`; `OfflineFallbackTest` |
| N5 | One bad image fails that image only | `ImageAnalysis::failed()`; `MedicalImagingAgentTest`, `FullAnalysisTest` |
| N6 | The zero-argument demo is offline even with a key present | `DemoRunner` constructs `OfflineVisionModel` directly; `CliTest` |
| N7 | Two runs over the same tree produce the same files | Sorted scan, sequential fan-out, injected clock; `FileScannerTest`, `FullAnalysisTest` |
| N8 | Context notes truncated at 2000 characters before reaching a prompt | `ClinicalContext`; `DisclaimerTest`, `GeminiAnalysisClientTest` |
| N9 | Images downscaled into a 1024 box before submission, never enlarged | `ImagePreparer`; `GeminiAnalysisClientTest` |
| N10 | A series path cannot escape the input root | `FileScanner::guardAgainstTraversal()`; `FileScannerTest` |
| N11 | Dependencies point inward only; the domain has no framework, I/O, clock or `$_ENV` | `LayeringTest` |
| N12 | PHPStan level 9 clean, PHPMD clean, PSR-12 clean | CI gates |

## 5. Architecture

```
                    ┌──────────────────────────────────────────┐
   bin/main.php ───▶│ Cli/          Application (composition)   │
                    │               ArgumentParser, RunAnalyze  │
                    │               DemoRunner, AnalysisPipeline│
                    └───────────────┬──────────────────────────┘
                                    │
                    ┌───────────────▼──────────────────────────┐
                    │ Workflow/     the NeuronAI graph adapter  │
                    │   FanOutImagesNode → ImageFanOut          │
                    │   AnalyzeImageNode (one per branch)       │
                    │   AggregateSeriesNode (the join)          │
                    │   AnalyzeEvolutionNode                    │
                    └───────────────┬──────────────────────────┘
                                    │ use cases only
                    ┌───────────────▼──────────────────────────┐
                    │ Application/  AnalyzeImage,               │
                    │               AggregateSeries,            │
                    │               AnalyzeEvolution            │
                    └───────────────┬──────────────────────────┘
                                    │ ports only
                    ┌───────────────▼──────────────────────────┐
                    │ Domain/       value objects, enums,       │
                    │               fairness rules, ports,      │
                    │               typed failures              │
                    └───────────────▲──────────────────────────┘
                                    │ implements
                    ┌───────────────┴──────────────────────────┐
                    │ Infrastructure/ FileScanner, ReportWriter,│
                    │                 SystemClock,              │
                    │                 Gemini/ (the model seam)  │
                    └──────────────────────────────────────────┘
```

Two ports, both in `Domain/Port/`:

- **`GeminiClient`** — three operations, none of which raises. Implemented by `GeminiAnalysisClient`
  and, in tests, by `FakeGeminiClient`. `LayeringTest` asserts the two signatures agree.
- **`ClinicalContextReader`** — one method. Exists so "an unreadable note degrades the synthesis, it
  does not fail the run" is testable without a filesystem.

Inside `Infrastructure/Gemini/` there is a second, narrower seam — `VisionModel`, one method wide —
with three implementations: `OfflineVisionModel` (canned), `GeminiVisionModel` (real, with Google
Search grounding), and `SafeVisionModel` (the first wrapping the second). That nesting is what makes
the offline-fallback invariant one object rather than a `try` in every call site.

## 6. Implementation map

| Concern | File |
| --- | --- |
| The disclaimer | `src/Domain/Disclaimer.php` |
| Output value objects | `src/Domain/{ImageAnalysis,SeriesSummary,TemporalAnalysis}.php` |
| Fairness probe | `src/Domain/Fairness/{FairnessRules,FairnessAssessment}.php` |
| Context truncation rule | `src/Domain/ClinicalContext.php` |
| Pipeline accumulator | `src/Domain/PipelineState.php` |
| Use cases | `src/Application/{AnalyzeImage,AggregateSeries,AnalyzeEvolution}.php` |
| Prompts (byte-identical) | `src/Infrastructure/Gemini/PromptLibrary.php` |
| Canned offline text | `src/Infrastructure/Gemini/OfflineVisionModel.php` |
| Live transport | `src/Infrastructure/Gemini/GeminiVisionModel.php` |
| Offline-fallback arm | `src/Infrastructure/Gemini/SafeVisionModel.php` |
| Image preparation (GD) | `src/Infrastructure/Gemini/ImagePreparer.php` |
| Response parsers | `src/Infrastructure/Gemini/ResponseParser.php` |
| Input scan | `src/Infrastructure/FileScanner.php` |
| Report writing | `src/Infrastructure/{ReportWriter,AnalysisJson,MarkdownReports}.php` |
| The graph | `src/Workflow/` |
| Graph topology as data | `src/Workflow/GraphTopology.php` |
| CLI | `src/Cli/`, `bin/main.php` |

## 7. Output contract

```
output/
├── combined_diagnostic_report.md    # the only file claiming anything about change over time
├── evolution_analysis.json
└── <seriesId>/
    ├── <imageName>_analysis.json    # one per image, including failed ones
    └── series_summary.md
```

JSON keys are camelCase and absent fields are omitted, byte-compatible with the TypeScript original's
`JSON.stringify`. Every JSON file has a `disclaimer`; every Markdown file opens with it under the
title and closes with the generator footer.

## 8. Threat model (short form)

| Threat | Mitigation here | Left open |
| --- | --- | --- |
| Prompt injection via a context note | Truncated at 2000 characters, wrapped in an explicit `<context>` block | No instruction-hierarchy enforcement; the model may still follow injected text |
| Path traversal via a symlinked series | `realpath` + prefix check against the resolved input root | — |
| Provider outage leaking an error into a clinical report | `SafeVisionModel` + the error-sentence fallback | — |
| Cost blow-up on a large study | 1024-box downscale, sequential fan-out, context cap | No token budget, no request cap |
| Output mistaken for a diagnosis | Disclaimer in every artefact and every prompt; deliberately non-clinical offline text | Nothing prevents a reader from ignoring it |
| PHI in the input tree | Nothing — this is why the demo generates its own blank images | Everything: de-identification, audit, access control, retention |

## 9. Testing strategy

| Tier | What it proves |
| --- | --- |
| **Unit** | The disclaimer text, the prompt templates, the fairness probe, the parsers, the value objects, the use cases against a fake port |
| **Integration** | The scanner and writer against real temp directories; the Gemini adapter against `Gemini\Testing\ClientFake`; the offline-fallback arm; the NeuronAI graph including empty fan-out and one failing branch |
| **E2E** | The whole command over generated and committed PNGs; the real process boundary via `proc_open`; the fairness regression with a demographic-skewed context file |
| **Architecture** | The layering rule, the two client implementations' signatures, strict types |
| **Live** (`@group live`) | One real Gemini run; asserts the safety contract survives a real response, not what the model said |

All default runs are keyless and open no socket.
