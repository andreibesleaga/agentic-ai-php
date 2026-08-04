<?php

declare(strict_types=1);

namespace AgenticAi\Ch08\MultiAgentEtl\Workflow;

use NeuronAI\Workflow\NodeInterface;
use NeuronAI\Workflow\Persistence\InMemoryPersistence;
use NeuronAI\Workflow\Persistence\PersistenceInterface;
use NeuronAI\Workflow\Workflow;
use NeuronAI\Workflow\WorkflowState;

/**
 * The ETL graph: five nodes, four events, one interrupt.
 *
 *   StartEvent → ExtractInvoiceNode → InvoiceExtracted → ExtractPricingNode
 *              → PricingExtracted   → TransformNode    → DataTransformed
 *              → AuditNode          → AuditPrepared    → HumanValidationNode → StopEvent
 *
 * The workflow id is fixed rather than NeuronAI's default `uniqid('workflow_')`:
 * resuming looks the interrupt up by that id, and a deterministic id keeps the
 * tests (and this file's behaviour) free of the wall clock.
 *
 * Persistence is in-memory because the run and the resume happen in one process,
 * inside `EtlPipeline::run()`. Swapping in `FilePersistence` or
 * `DatabasePersistence` is all it takes to park the board for a human who will
 * approve it tomorrow — see the README's *Production notes*.
 */
final class EtlWorkflow extends Workflow
{
    public const string WORKFLOW_ID = 'ch08-multi-agent-etl';

    /**
     * @param list<NodeInterface> $etlNodes in board order
     */
    public function __construct(
        array $etlNodes,
        WorkflowState $state,
        ?PersistenceInterface $persistence = null,
    ) {
        parent::__construct(
            persistence: $persistence ?? new InMemoryPersistence(),
            resumeToken: self::WORKFLOW_ID,
            state: $state,
        );

        $this->addNodes($etlNodes);
    }
}
