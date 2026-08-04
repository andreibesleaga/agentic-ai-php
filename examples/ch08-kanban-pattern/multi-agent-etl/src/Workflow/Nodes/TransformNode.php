<?php

declare(strict_types=1);

namespace AgenticAi\Ch08\MultiAgentEtl\Workflow\Nodes;

use AgenticAi\Ch08\MultiAgentEtl\Workflow\Events\DataTransformed;
use AgenticAi\Ch08\MultiAgentEtl\Workflow\Events\PricingExtracted;
use NeuronAI\Workflow\WorkflowState;

/**
 * Card 3 — Transform Delta reconciles both extractions into one JSON object. Its
 * prompt quotes cards 1 and 2 through `{taskResult:task1}` / `{taskResult:task2}`,
 * which `TaskNode` resolves against the board immediately before the call.
 */
final class TransformNode extends TaskNode
{
    public function __invoke(PricingExtracted $event, WorkflowState $state): DataTransformed
    {
        $this->work($state);

        return new DataTransformed();
    }
}
