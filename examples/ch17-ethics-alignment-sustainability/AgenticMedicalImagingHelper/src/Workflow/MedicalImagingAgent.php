<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Workflow;

use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\PipelineState;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\Port\ClinicalContextReader;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\Port\GeminiClient;
use NeuronAI\Workflow\NodeInterface;

/**
 * The graph adapter — the one place this port genuinely differs from the
 * TypeScript original and the Python port.
 *
 * All three describe the same pipeline; each expresses fan-out in the primitive
 * its ecosystem actually has:
 *
 * - **TypeScript / LangGraph.js** — one node containing `Promise.all` over the
 *   images, capped by `p-limit`.
 * - **Python / LangGraph** — a conditional edge returning a list of `Send`s,
 *   with an append reducer on `image_results` doing the fan-in.
 * - **PHP / NeuronAI** — a fork node returning a `ParallelEvent` whose branch
 *   results are collected onto the event itself, then routed to a join node.
 *
 * NeuronAI's default executor runs those branches **sequentially**, which is
 * exactly what the plan specifies for this port: PHP has no `await`, and a
 * medical pipeline that quietly ran N vision calls at once would be a cost and
 * rate-limit surprise, not a feature. The ordering guarantee that buys — branch
 * results in scan order — is what makes the reports reproducible.
 *
 * Nothing below this class knows any of that: the nodes hold use cases, the use
 * cases hold ports, and {@see PipelineStateBag} is the only translator.
 */
final readonly class MedicalImagingAgent
{
    private GraphNodes $graphNodes;

    public function __construct(GeminiClient $client, ClinicalContextReader $contexts)
    {
        $this->graphNodes = new GraphNodes($client, $contexts);
    }

    /** Run the whole pipeline and return the final state. */
    public function run(PipelineState $initial): PipelineState
    {
        $workflow = new MedicalImagingWorkflow($this->nodes(), PipelineStateBag::initial($initial));

        return PipelineStateBag::read($workflow->init()->run());
    }

    /** @return list<NodeInterface> the graph's nodes, in topology order */
    public function nodes(): array
    {
        return $this->graphNodes->all();
    }
}
