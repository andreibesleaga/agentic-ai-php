<?php

declare(strict_types=1);

namespace AgenticAi\Ch08\MultiAgentEtl\Workflow\Nodes;

use AgenticAi\Ch08\MultiAgentEtl\Workflow\Events\AuditPrepared;
use AgenticAi\Ch08\MultiAgentEtl\Workflow\Events\DataTransformed;
use NeuronAI\Workflow\WorkflowState;

/**
 * Card 4 — QA Gamma re-does the arithmetic and prepares the ERP payload.
 *
 * This is the card the TypeScript original marks `externalValidationRequired`,
 * so `TaskNode::work()` parks it in AWAITING_VALIDATION rather than DONE. The
 * human gate itself is the next node.
 */
final class AuditNode extends TaskNode
{
    public function __invoke(DataTransformed $event, WorkflowState $state): AuditPrepared
    {
        $this->work($state);

        return new AuditPrepared();
    }
}
