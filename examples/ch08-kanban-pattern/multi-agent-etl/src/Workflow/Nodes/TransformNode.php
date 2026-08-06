<?php

declare(strict_types=1);

namespace AgenticAi\Ch08\MultiAgentEtl\Workflow\Nodes;

use AgenticAi\Ch08\MultiAgentEtl\Workflow\CardWorker;
use AgenticAi\Ch08\MultiAgentEtl\Workflow\Events\DataTransformed;
use AgenticAi\Ch08\MultiAgentEtl\Workflow\Events\PricingExtracted;
use NeuronAI\Workflow\Node;
use NeuronAI\Workflow\WorkflowState;

/**
 * Card 3 — Transform Delta reconciles both extractions into one JSON object. Its
 * prompt quotes cards 1 and 2 through `{taskResult:task1}` / `{taskResult:task2}`,
 * which the worker resolves against the board immediately before the call.
 *
 * The node is deliberately thin: NeuronAI wires the graph by reflecting on this
 * `__invoke` signature, so the class exists to *declare an edge* — everything it
 * actually does lives in {@see CardWorker}.
 *
 * `$event` is not dead weight: its *type* is how the edge into this node is
 * declared, so the parameter must be named even though the body never reads it.
 *
 * @SuppressWarnings("PHPMD.UnusedFormalParameter")
 */
final class TransformNode extends Node
{
    public function __construct(private readonly CardWorker $worker)
    {
    }

    public function __invoke(PricingExtracted $event, WorkflowState $state): DataTransformed
    {
        $this->worker->work($state);

        return new DataTransformed();
    }
}
