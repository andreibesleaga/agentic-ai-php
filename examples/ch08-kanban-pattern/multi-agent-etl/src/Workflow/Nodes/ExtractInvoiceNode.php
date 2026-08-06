<?php

declare(strict_types=1);

namespace AgenticAi\Ch08\MultiAgentEtl\Workflow\Nodes;

use AgenticAi\Ch08\MultiAgentEtl\Workflow\CardWorker;
use AgenticAi\Ch08\MultiAgentEtl\Workflow\Events\InvoiceExtracted;
use NeuronAI\Workflow\Events\StartEvent;
use NeuronAI\Workflow\Node;
use NeuronAI\Workflow\WorkflowState;

/**
 * Card 1 — Extraction Alpha reads the invoice fixture and summarises it.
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
final class ExtractInvoiceNode extends Node
{
    public function __construct(private readonly CardWorker $worker)
    {
    }

    public function __invoke(StartEvent $event, WorkflowState $state): InvoiceExtracted
    {
        $this->worker->work($state);

        return new InvoiceExtracted();
    }
}
