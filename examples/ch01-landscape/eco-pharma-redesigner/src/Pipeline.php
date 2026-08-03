<?php

declare(strict_types=1);

namespace AgenticAi\Ch01\EcoPharmaRedesigner;

use AgenticAi\Ch01\EcoPharmaRedesigner\Gemini\GenerateRequest;
use AgenticAi\Ch01\EcoPharmaRedesigner\Gemini\StructuredModel;

/**
 * The three-agent pipeline (port of `src/pipeline.ts`).
 *
 *     image + drug specs -> Vision -> ESG -> Auditor/Synthesizer -> final report
 *
 * Each stage is one structured LLM call whose validated output is the next
 * one's typed input. Chapter 1 uses this shape as the canonical **PoC Trap**:
 * the easiest multi-agent architecture to write and the hardest to operate —
 * one synchronous chain, no retries, no state, no checkpoint. Almost everything
 * later chapters build exists because this shape stops scaling.
 *
 * The prompts below are the TypeScript original's, character for character
 * (including the auditor's odd indentation): they are printed in the book.
 */
final readonly class Pipeline
{
    public function __construct(
        private StructuredModel $model,
        private SchemaParser $parser = new SchemaParser(),
    ) {
    }

    /** Agent 1 — multimodal context extraction: image + spec text in, typed out. */
    public function runVisionAgent(string $image, string $drugSpecs): VisionOutput
    {
        $prompt = 'Extract the materials from this packaging image. Also extract the key chemical '
            . "constraints from these specs: {$drugSpecs}";

        return $this->parser->visionOutput($this->model->generate(
            new GenerateRequest(Schema::Vision, $prompt, $image),
        ));
    }

    /** Agent 2 — sustainability proposer. Sees only the vision agent's output. */
    public function runEsgAgent(VisionOutput $context): EsgOutput
    {
        $prompt = 'Given these current materials: ' . implode(', ', $context->currentMaterials)
            . '. Propose 3 highly sustainable alternative packaging materials.';

        return $this->parser->esgOutput($this->model->generate(
            new GenerateRequest(Schema::Esg, $prompt),
        ));
    }

    /**
     * Agents 3 and 4 — FDA auditor plus synthesizer, deliberately fused into a
     * single call exactly as the TypeScript original does.
     */
    public function runAuditorAgent(VisionOutput $context, EsgOutput $proposals): FinalReport
    {
        $alternatives = $proposals->toPromptJson();

        $prompt = "\n      You are an FDA Auditor. \n"
            . '      Drug Constraints: ' . implode(', ', $context->chemicalConstraints) . ".\n"
            . "      ESG Proposals: {$alternatives}.\n"
            . "      \n"
            . "      Task: Reject any proposals that violate the drug constraints (e.g., paper fails moisture barriers). \n"
            . "      Output the final approved redesign.\n    ";

        return $this->parser->finalReport($this->model->generate(
            new GenerateRequest(Schema::FinalReport, $prompt),
        ));
    }
}
