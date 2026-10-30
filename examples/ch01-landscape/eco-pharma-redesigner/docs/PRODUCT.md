# Eco-Pharma Redesigner (PHP) — Product Design

> Companion document for **Chapter 1** of *Agentic AI Architectures: Multi-Agent System Patterns with
> TypeScript*. This is the PHP replica; the TypeScript original's own `docs/PRODUCT.md` lives at
> `agentic-ai-architectures/examples/ch01-landscape/eco-pharma-redesigner/docs/PRODUCT.md`.

## 1. Summary

A multiple-agent PoC pipeline that proposes more sustainable pharma packaging. A **vision agent**
extracts current materials and chemical constraints from a packaging image; an **ESG agent** proposes
substitute materials with scores and justifications; an **auditor/synthesizer** rejects the ones that
violate the drug's constraints and emits the approved redesign. Built on `google-gemini-php/client`
with schema-constrained generation and hand-written validation at every boundary. The Chapter 1
canonical example of the linear multi-agent pipeline shape — and of why it does not scale.

> **Correction carried over from the Python port, verified against `src/pipeline.ts`:** the
> TypeScript original runs **three** agents (`runVisionAgent` → `runESGAgent` → `runAuditorAgent`),
> not the two the TypeScript `docs/PRODUCT.md` describes. All three are ported here.

## 2. PRD — Product Requirements

- **Audience.** Pharma packaging product teams running early-stage redesign sprints; chemists who
  want an LLM-aided shortlist before lab work.
- **Problem.** Sustainability redesign requires merging visual analysis (the current packaging) with
  constraint reasoning (chemical stability, regulatory headers). One model on unstructured prompts
  hallucinates suggestions; chaining structured agents fixes the contract.
- **Goals.** (a) extract `currentMaterials[]` + `chemicalConstraints[]` from an image + spec text;
  (b) propose alternatives carrying `material`, `reasoning` and `sustainabilityScore`; (c) reject the
  ones that violate the constraints and justify the survivor; (d) validate every output at the seam;
  (e) run with no API key.
- **Non-goals.** Replacing the chemist; lab validation; regulatory submission generation; retries,
  persistence or orchestration — their absence is the chapter's point.
- **Acceptance criteria.** (a) each agent returns its typed contract or throws
  `InvalidAnalysisException` naming the offending field; (b) the ESG agent's proposals each carry a
  material and a justification; (c) malformed model output fails at the schema boundary, never
  downstream; (d) `bin/main.php` exits 0 with every provider key unset.

## 3. SPEC — Functional & Non-Functional

**Functional**

- Three methods on `Pipeline`: `runVisionAgent(string $image, string $drugSpecs)`,
  `runEsgAgent(VisionOutput)`, `runAuditorAgent(VisionOutput, EsgOutput)`.
- Contracts as `final readonly` value objects: `VisionOutput`, `EsgOutput` (of `Proposal`),
  `FinalReport` (of `RejectedProposal` + `ApprovedRedesign`) — camelCase on the wire.
- `Schema` (backed enum) names each contract, keys the canned fixture, and builds the OpenAPI-subset
  `Gemini\Data\Schema` that constrains generation as `responseSchema`.
- LLM seam: `StructuredModel::generate(GenerateRequest): array`, with `GeminiModel`, `CannedModel`
  and `SafeModel` behind it; `ModelFactory` chooses on `GOOGLE_API_KEY` / `GEMINI_API_KEY`.
- Image input is raw bytes, sent as a `Gemini\Data\Blob` — an `inlineData` base64 part in the same
  request as the prompt.

**Non-functional**

- `declare(strict_types=1)` everywhere; PHPStan level 9; PHPMD complexity limits; PSR-12.
- No network at test time — the adapter is exercised through the client library's own
  `Gemini\Testing\ClientFake` and through its real transporter over a Guzzle `MockHandler`; live
  tests are `@group live` and excluded by default.
- Determinism: no clock, no randomness anywhere in the pipeline; the offline path is a fixture
  replay, so the same input always produces the same report.
- One LLM provider key, optional. Structured generation rather than free-form text.

**Out-of-scope**

- Multi-turn dialogue, persistent state, evaluation harness (deferred to Ch 14), supplier price
  lookup.

## 4. User Stories

1. *As a packaging engineer, I want a structured list of current materials extracted from a photo so
   that I don't have to type them.*
   Given a packaging image, `runVisionAgent()` returns a `VisionOutput` with `currentMaterials` and
   `chemicalConstraints`.

2. *As a packaging engineer, I want substitute materials each tied to a justification so that I can
   defend the shortlist to a chemist.*
   Given a `VisionOutput`, `runEsgAgent()` returns `EsgOutput.proposedAlternatives[]` where every
   entry has a material, a reason and a score.

3. *As a compliance reviewer, I want unsafe proposals rejected with a stated reason so that the
   shortlist is auditable.*
   Given the context and the proposals, `runAuditorAgent()` returns a `FinalReport` whose
   `rejectedProposals[]` name the constraint each one violated.

4. *As a developer, I want schema-validated outputs so that I catch the model's mistakes at the seam.*
   Given a response violating the contract, `InvalidAnalysisException` is thrown naming the field —
   e.g. `EsgOutput.proposedAlternatives[0].sustainabilityScore must be a number.`

5. *As a reader without an API key, I want the example to run anyway.*
   With both key variables unset the pipeline replays `fixtures/analysis.json` and exits 0; with a
   key set but the call failing, it degrades to the same fixture rather than crashing.

## 5. Architecture

Context, runtime and component diagrams are shared with the TypeScript original — the architecture is
unchanged by the port; only the stack labels differ (PHP 8.3 + `google-gemini-php/client` in place of
Bun + Vercel AI SDK). See
`agentic-ai-architectures/examples/ch01-landscape/eco-pharma-redesigner/docs/` for `context.png`,
`runtime.png` and `components.png`.

The PHP-specific shape:

```
bin/main.php  (the edge: env, fixtures, wiring)
   │
   ├── ModelFactory ──> StructuredModel ──┬── GeminiModel ───> google-gemini-php/client ──> generativelanguage.googleapis.com
   │                                      ├── SafeModel ─────> (real, else CannedModel)
   │                                      └── CannedModel ───> fixtures/analysis.json
   └── Pipeline
        ├── Schema           (responseSchema: constrains generation)
        └── SchemaParser ──> ReportParser ──> JsonShape   (validates the response)
```

Both halves of the discipline are visible: the schema goes *out* to constrain the model, and the same
contract is enforced *coming back*.

## 6. Implementation Map

| Chapter primitive (§) | Implementation |
|------------------------|-----------------|
| Linear multi-agent pipeline (Ch1 §1.6) | `Pipeline` chains vision → ESG → auditor |
| Structured outputs (Ch5 ingestion lens) | `Schema::responseSchema()` + `SchemaParser` |
| Vision-capable model (Ch13 multi-modal preview) | `GeminiModel::parts()` — the `Data\Blob` inline base64 image part |
| ACI typing (Ch3 §3.3.2) | The five contract value objects; `InvalidAnalysisException` at the seam |
| Boundary validation (level 9) | `JsonShape` — every `mixed` narrowed with a named field |
| Offline-fallback invariant | `ModelFactory` + `CannedModel` + `SafeModel` |

## 7. Summary

This is the smallest of the three Chapter 1 projects and the cleanest illustration of a **PoC
multi-agent pipeline**: image-in, structured-out, structured-in, structured-out. Chapter 5
generalises the structured-output pattern across an ingestion pipeline; Chapter 13 builds the
multi-modal capability into a full personal agent; Chapter 17 fans the same Gemini vision call out
over a series. The pipeline's value is not the agents but the rigid schema discipline at each
boundary — the same discipline that scales to production-grade agents later in the book.

For the PHP port specifically, the second artifact of record is the **adapter-behind-a-seam pattern**:
an interface at the I/O seam, a thin adapter over a maintained provider client, a deterministic
offline twin, a fallback decorator, and a stub for tests. Chapter 4's `research-loop` establishes the
identical shape for Anthropic; Chapters 5, 13, 14 and 17 reuse it. The adapter is what keeps the
provider library replaceable: it is the only file that names a `Gemini\` class other than `Schema`.

## 8. References

- Manuscript: Ch1 §1.6 (three Ch1 projects overview), explicit `._File:` callouts for
  `src/schemas.ts` + `src/pipeline.ts`.
- Code: `src/Pipeline.php`, `src/Schema.php`, `src/SchemaParser.php`, `src/Gemini/`, `bin/main.php`;
  tests under `tests/`.
- External: Google Gemini API (`v1beta/models/{model}:generateContent`, `x-goog-api-key`) through
  `google-gemini-php/client` 2.7.4 over Guzzle. There is **no official Google PHP SDK**; this port
  adopts the maintained community client, and the alternatives are listed in `awesome-ai-php`.
- Cross-chapter: Ch3 §3.3.2 (ACI), Ch4 (the loop and checkpoint that answer the PoC Trap),
  Ch5 (ingestion + validation), Ch13 (multi-modal personal agent), Ch17 (medical-imaging helper).
