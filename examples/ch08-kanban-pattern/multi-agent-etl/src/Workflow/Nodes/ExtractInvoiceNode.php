<?php

declare(strict_types=1);

namespace AgenticAi\Ch08\MultiAgentEtl\Workflow\Nodes;

use AgenticAi\Ch08\MultiAgentEtl\Workflow\Events\InvoiceExtracted;
use NeuronAI\Workflow\Events\StartEvent;
use NeuronAI\Workflow\WorkflowState;

/**
 * Card 1 — Extraction Alpha reads the invoice. The first node of the graph:
 * NeuronAI starts at whichever node accepts a `StartEvent`.
 */
final class ExtractInvoiceNode extends TaskNode
{
    public function __invoke(StartEvent $event, WorkflowState $state): InvoiceExtracted
    {
        $this->work($state);

        return new InvoiceExtracted();
    }
}
