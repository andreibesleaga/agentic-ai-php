<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Workflow\Nodes;

use AgenticAi\Ch17\AgenticMedicalImagingHelper\Application\AnalyzeEvolution;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Workflow\Events\SeriesAggregated;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Workflow\PipelineStateBag;
use NeuronAI\Workflow\Events\StopEvent;
use NeuronAI\Workflow\Node;
use NeuronAI\Workflow\WorkflowState;

/**
 * The last node: compare the series summaries, then stop the workflow.
 *
 * `$event` is not dead weight: its *type* is how the edge into this node is
 * declared, so the parameter must be named even though the body never reads it.
 *
 * @SuppressWarnings("PHPMD.UnusedFormalParameter")
 */
final class AnalyzeEvolutionNode extends Node
{
    public function __construct(private readonly AnalyzeEvolution $analyzeEvolution)
    {
    }

    public function __invoke(SeriesAggregated $event, WorkflowState $state): StopEvent
    {
        $pipeline = PipelineStateBag::read($state);
        PipelineStateBag::write($state, $pipeline->withEvolutionResult(($this->analyzeEvolution)($pipeline)));

        return new StopEvent();
    }
}
