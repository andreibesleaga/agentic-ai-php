<?php

declare(strict_types=1);

namespace AgenticAi\Ch08\MultiAgentEtl\Workflow\Nodes;

use AgenticAi\Ch08\MultiAgentEtl\Workflow\CardWorker;
use AgenticAi\Ch08\MultiAgentEtl\Workflow\Events\AuditPrepared;
use AgenticAi\Ch08\MultiAgentEtl\Workflow\Events\DataTransformed;
use NeuronAI\Workflow\Node;
use NeuronAI\Workflow\WorkflowState;

/**
 * Card 4 — QA Gamma re-does the arithmetic and prepares the ERP payload.
 *
 * This is the card the TypeScript original marks `externalValidationRequired`, so
 * it parks in AWAITING_VALIDATION rather than DONE. The human gate is the next
 * node.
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
final class AuditNode extends Node
{
    public function __construct(private readonly CardWorker $worker)
    {
    }

    public function __invoke(DataTransformed $event, WorkflowState $state): AuditPrepared
    {
        $this->worker->work($state);

        return new AuditPrepared();
    }
}
