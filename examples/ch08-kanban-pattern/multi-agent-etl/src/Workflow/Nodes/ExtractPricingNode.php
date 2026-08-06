<?php

declare(strict_types=1);

namespace AgenticAi\Ch08\MultiAgentEtl\Workflow\Nodes;

use AgenticAi\Ch08\MultiAgentEtl\Workflow\CardWorker;
use AgenticAi\Ch08\MultiAgentEtl\Workflow\Events\InvoiceExtracted;
use AgenticAi\Ch08\MultiAgentEtl\Workflow\Events\PricingExtracted;
use NeuronAI\Workflow\Node;
use NeuronAI\Workflow\WorkflowState;

/**
 * Card 2 — Extraction Beta reads the historical pricing fixture.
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
final class ExtractPricingNode extends Node
{
    public function __construct(private readonly CardWorker $worker)
    {
    }

    public function __invoke(InvoiceExtracted $event, WorkflowState $state): PricingExtracted
    {
        $this->worker->work($state);

        return new PricingExtracted();
    }
}
