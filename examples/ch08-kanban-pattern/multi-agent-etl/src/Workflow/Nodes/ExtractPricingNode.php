<?php

declare(strict_types=1);

namespace AgenticAi\Ch08\MultiAgentEtl\Workflow\Nodes;

use AgenticAi\Ch08\MultiAgentEtl\Workflow\Events\InvoiceExtracted;
use AgenticAi\Ch08\MultiAgentEtl\Workflow\Events\PricingExtracted;
use NeuronAI\Workflow\WorkflowState;

/**
 * Card 2 — Extraction Beta reads the historical pricing table.
 *
 * The two extractions are independent and NeuronAI can fan them out with a
 * `ParallelEvent`; this port keeps them sequential. See the README's
 * *Simplifications* section: parallel branches need the `AsyncExecutor`, whose
 * `amphp/amp` dependency NeuronAI only carries in `require-dev`.
 */
final class ExtractPricingNode extends TaskNode
{
    public function __invoke(InvoiceExtracted $event, WorkflowState $state): PricingExtracted
    {
        $this->work($state);

        return new PricingExtracted();
    }
}
