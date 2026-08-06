# Chapter 17 — Ethics, Alignment and Sustainability

*Short orientation for the PHP port. Summarised in this repository's own words.*

## The core idea

Every earlier chapter asks *can the system do this?* Chapter 17 asks *what does it do when it is
wrong, and who finds out?* The answer is structural rather than editorial. The caveat cannot be
dropped — an output object without one cannot be constructed. Uncertainty is a state, not a failure:
`Inconclusive` and `SingleSeries` are ordinary members of the progression enum, next to `Improving`.
One unreadable image becomes a `status: error` record inside the report rather than a silently
shorter list. And cost is an ethical property, not an ops one: a 1024-pixel downscale before
submission, a 2000-character cap on free-text context, a fan-out that does not silently open N
connections.

## How it applies to this chapter's example

`AgenticMedicalImagingHelper/` is a fan-out / fan-in pipeline over a study.
`src/Workflow/Nodes/FanOutImagesNode.php` opens one branch per image, `AnalyzeImageNode` runs each,
`AggregateSeriesNode` synthesises per series, and `AnalyzeEvolutionNode` is the only step that claims
anything about change over time. Those three aggregation levels stay separate use cases
(`src/Application/AnalyzeImage.php`, `AggregateSeries.php`, `AnalyzeEvolution.php`) because they are
three different claims with three different confidence profiles. `src/Domain/Disclaimer.php` is the
caveat that cannot be omitted; `src/Infrastructure/Gemini/` holds the vision model, its offline
stand-in and the downscaler; `tests/Unit/GraphTopologyTest.php` and
`tests/Architecture/LayeringTest.php` make the structure a failing test rather than a paragraph.

The fairness probe sits beside the pipeline, not inside it — a deliberately crude substring heuristic
run as a regression test over generated output (`tests/E2E/FairnessRegressionTest.php`) rather than as
a runtime gate, because a filter with a sixteen-word vocabulary deciding what a clinician may read
would be worse than the problem. Offline output is deliberately **non-clinical**, and
`src/Cli/DemoRunner.php` — the zero-argument demo — is **always offline even when a key is set**: the
placeholder names no modality, offers no diagnosis and says in every section that no model was
called, because a plausible-looking placeholder is more dangerous than no output at all.

## The three ports side by side

| | TypeScript (original) | Python | PHP (this repo) |
| --- | --- | --- | --- |
| Graph library | `@langchain/langgraph` | `langgraph` | **NeuronAI `Workflow`** — already a Ch 8 dependency, so zero new packages |
| Fan-out | `Promise.all` inside one node | a conditional edge from `START` returning `list[Send]` | a fork node returning `Events\ParallelEvent`, one branch per image |
| Fan-in | the array the node returns | an append reducer (`operator.add`) on the results channel | branches collect onto the `ParallelEvent`, which routes to a join node |
| Branch isolation | shared closure state | LangGraph channel writes | deep clone of the state per branch; a branch returns on a `StopEvent` |
| Node wiring | explicit `addNode` / `addEdge` | explicit `add_node` / `add_conditional_edges` | reflection over each node's `__invoke` signature; edges implied by types |
| Concurrency | `p-limit(options.concurrency)` | `max_concurrency` in the invoke config | **sequential**; `--concurrency` is accepted and reported, not obeyed |
| Vision SDK | `@google/generative-ai` | `google-genai` | `google-gemini-php/client` (community; there is no official Google PHP SDK) |
| Image preprocessing | `sharp().resize(1024, 1024, { fit: "inside" })` | `Pillow.thumbnail((1024, 1024))` | GD `imagescale` with a computed `min(ratio, 1.0)` |
| Uncertainty modelling | string unions | `Literal[...]` | backed enums, serialising to the same strings |
| Disclaimer enforcement | non-optional interface field | dataclass field default | constructor default on a `final readonly class` |
| Keyless run | refuses to start (exit `1`) | full offline run, exit `0` | full offline run, exit `0` |

The graph adapter is the one real divergence: LangGraph.js's `Promise.all`, langgraph's `Send` and
NeuronAI's `ParallelEvent` are three spellings of one idea. The safety text does not vary at all —
disclaimer, both prompt builders and both Markdown report templates are **byte-identical** across the
ports, verified by diffing rendered output, because a paraphrase would be a silent change to a
medical caveat.
